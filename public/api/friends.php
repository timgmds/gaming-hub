<?php
/**
 * Équipage (amis)
 *   GET  ?action=search&q=…                 → joueurs correspondants
 *   GET  ?action=list                       → amis + présence (rafraîchissement de la page Équipage)
 *   POST ?action=request  {username|user_id}
 *   POST ?action=accept   {id}  /  ?action=decline {id}
 *   POST ?action=remove   {user_id}
 *   POST ?action=invite   {user_id, game: puissance4|echecs} → crée une salle privée et prévient l'ami
 */

require dirname(__DIR__, 2) . '/src/api.php';

apiBoot();
apiReleaseSession();
$db = getDB();
$me = getUserId();
$action = $_GET['action'] ?? '';

if ($action === 'search') {
    $q = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($q) < 2) {
        apiOk(['users' => []]);
    }
    // Les pseudos ne contiennent que [a-zA-Z0-9_] : on retire le reste et on échappe « _ »
    $like = str_replace('_', '\\_', preg_replace('/[^a-zA-Z0-9_]/', '', $q)) . '%';
    $rows = $db->fetchAll(
        'SELECT id, username FROM users WHERE username LIKE ? AND id <> ? ORDER BY username LIMIT 8',
        [$like, $me]
    );
    $users = array_map(function ($u) use ($me) {
        $f = friendship($me, (int) $u['id']);
        return [
            'id' => (int) $u['id'],
            'username' => $u['username'],
            'relation' => $f ? ($f['status'] === 'accepted' ? 'friend' : ($f['from_me'] ? 'sent' : 'received')) : 'none',
        ];
    }, $rows);
    apiOk(['users' => $users]);
}

if ($action === 'list') {
    $friends = array_map(fn ($f) => [
        'id' => (int) $f['id'],
        'username' => $f['username'],
        'online' => (bool) $f['online'],
        'seen' => timeAgo($f['last_seen']),
    ], friendsOf($me));
    apiOk(['friends' => $friends]);
}

apiRequirePost();
$in = apiInput();

/** Joueur ciblé par user_id ou username */
function targetUser(Database $db, array $in, int $me): array
{
    if (!empty($in['user_id'])) {
        $u = $db->fetch('SELECT id, username FROM users WHERE id = ?', [(int) $in['user_id']]);
    } else {
        $u = $db->fetch('SELECT id, username FROM users WHERE username = ?', [trim((string) ($in['username'] ?? ''))]);
    }
    if (!$u) {
        apiFail('Aucun pirate ne porte ce nom.');
    }
    if ((int) $u['id'] === $me) {
        apiFail("Tu fais déjà partie de ton propre équipage !");
    }
    return $u;
}

if ($action === 'request') {
    $target = targetUser($db, $in, $me);
    $tid = (int) $target['id'];
    $existing = friendship($me, $tid);

    if ($existing && $existing['status'] === 'accepted') {
        apiFail($target['username'] . ' est déjà dans ton équipage.');
    }
    if ($existing && $existing['status'] === 'pending' && !$existing['from_me']) {
        // Il m'avait déjà demandé : on accepte directement
        $db->execute("UPDATE friendships SET status = 'accepted' WHERE id = ?", [$existing['id']]);
        notify($tid, 'friend_accepted', ['from' => getUsername()]);
        checkAchievements($me);
        checkAchievements($tid);
        apiOk(['status' => 'friend', 'message' => $target['username'] . ' rejoint ton équipage !']);
    }
    if ($existing) {
        apiFail('Demande déjà envoyée, patience moussaillon.');
    }
    $id = $db->insert('INSERT INTO friendships (user_id1, user_id2, status) VALUES (?, ?, ?)', [$me, $tid, 'pending']);
    notify($tid, 'friend_request', ['from' => getUsername(), 'request_id' => $id]);
    apiOk(['status' => 'sent', 'message' => 'Demande envoyée à ' . $target['username'] . '.']);
}

if ($action === 'accept' || $action === 'decline') {
    $id = (int) ($in['id'] ?? 0);
    $req = $db->fetch(
        "SELECT f.id, f.user_id1, u.username FROM friendships f JOIN users u ON u.id = f.user_id1
         WHERE f.id = ? AND f.user_id2 = ? AND f.status = 'pending'",
        [$id, $me]
    );
    if (!$req) {
        apiFail('Cette demande n\'existe plus.');
    }
    if ($action === 'accept') {
        $db->execute("UPDATE friendships SET status = 'accepted' WHERE id = ?", [$id]);
        notify((int) $req['user_id1'], 'friend_accepted', ['from' => getUsername()]);
        checkAchievements($me);
        checkAchievements((int) $req['user_id1']);
        apiOk(['message' => $req['username'] . ' rejoint ton équipage !']);
    }
    $db->execute('DELETE FROM friendships WHERE id = ?', [$id]);
    apiOk(['message' => 'Demande refusée.']);
}

if ($action === 'remove') {
    $tid = (int) ($in['user_id'] ?? 0);
    $db->execute(
        'DELETE FROM friendships WHERE (user_id1 = ? AND user_id2 = ?) OR (user_id1 = ? AND user_id2 = ?)',
        [$me, $tid, $tid, $me]
    );
    apiOk();
}

if ($action === 'invite') {
    $target = targetUser($db, $in, $me);
    $game = (string) ($in['game'] ?? '');
    if (!in_array($game, ['puissance4', 'echecs'], true)) {
        apiFail('Jeu inconnu.');
    }
    if (!areFriends($me, (int) $target['id'])) {
        apiFail('Tu ne peux défier que les membres de ton équipage.');
    }

    // Invitation dans une salle privée déjà ouverte (depuis l'écran d'attente)
    $code = strtoupper(trim((string) ($in['code'] ?? '')));
    if ($code !== '') {
        $room = $db->fetch(
            "SELECT id FROM multiplayer_rooms WHERE room_code = ? AND game_type = ? AND player1_id = ? AND status = 'waiting'",
            [$code, $game, $me]
        );
        if (!$room) {
            apiFail("Cette salle n'est plus ouverte.");
        }
        notify((int) $target['id'], 'invite', ['from' => getUsername(), 'game' => $game, 'code' => $code]);
        apiOk(['redirect' => duelPageUrl($game, ['id' => (int) $room['id']])]);
    }

    $result = $db->transaction(function (Database $db) use ($game, $me) {
        roomCleanupMine($db, $game, $me);
        $initial = $game === 'echecs' ? chessInitialState() : ['board' => p4EmptyBoard()];
        return roomCreate($db, $game, $me, false, $initial);
    });
    notify((int) $target['id'], 'invite', ['from' => getUsername(), 'game' => $game, 'code' => $result['code']]);
    apiOk(['redirect' => duelPageUrl($game, ['id' => $result['room_id']])]);
}

apiFail('Action inconnue.', 404);
