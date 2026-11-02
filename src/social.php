<?php
/**
 * Équipage (amis), notifications, fil d'activité, ELO.
 */

// ------------------------------------------------------------
// Notifications
// ------------------------------------------------------------

/**
 * Types : friend_request, friend_accepted, invite, match_start, achievement, admin
 * $data : données libres (pseudo de l'expéditeur, jeu, code de salle…)
 */
function notify(int $userId, string $type, array $data = []): void
{
    getDB()->execute(
        'INSERT INTO notifications (user_id, type, data) VALUES (?, ?, ?)',
        [$userId, $type, json_encode($data, JSON_UNESCAPED_UNICODE)]
    );
    // On garde les 100 dernières par joueur
    getDB()->execute(
        'DELETE FROM notifications WHERE user_id = ? AND id < (
            SELECT id FROM (SELECT id FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1 OFFSET 99) t
         )',
        [$userId, $userId]
    );
}

function unreadNotifications(int $userId): int
{
    return (int) getDB()->value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
}

/** Notifications prêtes à afficher (texte, lien, actions) */
function listNotifications(int $userId, int $limit = 30): array
{
    $rows = getDB()->fetchAll(
        'SELECT id, type, data, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)),
        [$userId]
    );
    $games = gameRegistry();
    $out = [];
    foreach ($rows as $row) {
        $d = json_decode($row['data'] ?? '', true) ?: [];
        $from = (string) ($d['from'] ?? '');
        $gameName = $games[$d['game'] ?? '']['name'] ?? 'un jeu';
        $item = [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'unread' => !$row['is_read'],
            'time' => timeAgo($row['created_at']),
            'from' => $from,
            'text' => '',
            'link' => null,
            'actions' => [],
        ];
        switch ($row['type']) {
            case 'friend_request':
                $item['text'] = "<b>" . e($from) . "</b> veut rejoindre ton équipage.";
                $item['actions'] = [['label' => 'Accepter', 'action' => 'accept', 'id' => (int) ($d['request_id'] ?? 0)],
                                    ['label' => 'Refuser', 'action' => 'decline', 'id' => (int) ($d['request_id'] ?? 0)]];
                break;
            case 'friend_accepted':
                $item['text'] = "<b>" . e($from) . "</b> a accepté ta demande. Bienvenue à bord !";
                $item['link'] = '/?page=crew';
                break;
            case 'invite':
                $item['text'] = "<b>" . e($from) . "</b> te défie à <b>" . e($gameName) . "</b> !";
                $item['link'] = duelPageUrl((string) ($d['game'] ?? ''), ['code' => (string) ($d['code'] ?? '')]);
                $item['actions'] = [['label' => 'Relever le défi', 'href' => $item['link']]];
                break;
            case 'match_start':
                $item['text'] = "<b>" . e($from) . "</b> a rejoint ta partie de <b>" . e($gameName) . "</b>.";
                $item['link'] = duelPageUrl((string) ($d['game'] ?? ''), ['id' => (int) ($d['room_id'] ?? 0)]);
                break;
            case 'achievement':
                $item['text'] = 'Nouveau sceau : <b>' . e($d['name'] ?? '') . '</b>';
                $item['link'] = '/?page=profile#sceaux';
                break;
            default:
                $item['text'] = e($d['text'] ?? 'Notification');
        }
        $out[] = $item;
    }
    return $out;
}

function duelPageUrl(string $game, array $params): string
{
    $page = $game === 'echecs' ? 'echecs-online' : 'puissance4-online';
    return '/?page=' . $page . '&' . http_build_query(array_filter($params));
}

// ------------------------------------------------------------
// Équipage (amis)
// ------------------------------------------------------------

/** Relation entre deux joueurs : null | ['id','status','from_me'] */
function friendship(int $me, int $other): ?array
{
    $row = getDB()->fetch(
        'SELECT id, user_id1, status FROM friendships
         WHERE (user_id1 = ? AND user_id2 = ?) OR (user_id1 = ? AND user_id2 = ?)',
        [$me, $other, $other, $me]
    );
    if (!$row) {
        return null;
    }
    return ['id' => (int) $row['id'], 'status' => $row['status'], 'from_me' => (int) $row['user_id1'] === $me];
}

/** Amis acceptés, avec présence en ligne */
function friendsOf(int $userId): array
{
    return getDB()->fetchAll(
        "SELECT u.id, u.username, ua.last_seen,
                (ua.last_seen IS NOT NULL AND ua.last_seen > NOW() - INTERVAL 5 MINUTE) AS online
         FROM friendships f
         JOIN users u ON u.id = IF(f.user_id1 = ?, f.user_id2, f.user_id1)
         LEFT JOIN user_activity ua ON ua.user_id = u.id
         WHERE (f.user_id1 = ? OR f.user_id2 = ?) AND f.status = 'accepted'
         ORDER BY online DESC, u.username",
        [$userId, $userId, $userId]
    );
}

function pendingFriendRequests(int $userId): array
{
    return getDB()->fetchAll(
        "SELECT f.id, u.id AS user_id, u.username, f.created_at
         FROM friendships f JOIN users u ON u.id = f.user_id1
         WHERE f.user_id2 = ? AND f.status = 'pending' ORDER BY f.id DESC",
        [$userId]
    );
}

function sentFriendRequests(int $userId): array
{
    return getDB()->fetchAll(
        "SELECT f.id, u.id AS user_id, u.username FROM friendships f JOIN users u ON u.id = f.user_id2
         WHERE f.user_id1 = ? AND f.status = 'pending' ORDER BY f.id DESC",
        [$userId]
    );
}

function areFriends(int $a, int $b): bool
{
    $f = friendship($a, $b);
    return $f !== null && $f['status'] === 'accepted';
}

// ------------------------------------------------------------
// ELO
// ------------------------------------------------------------

function ratingGet(int $userId, string $game): array
{
    $row = getDB()->fetch('SELECT rating, peak, games, wins, losses, draws FROM ratings WHERE user_id = ? AND game_type = ?', [$userId, $game]);
    return $row ? array_map('intval', $row) : ['rating' => 1200, 'peak' => 1200, 'games' => 0, 'wins' => 0, 'losses' => 0, 'draws' => 0];
}

/** Applique le résultat d'un duel (score1 = 1 / 0.5 / 0 pour le joueur 1) ; renvoie [id => variation] */
function ratingApply(string $game, int $p1, int $p2, float $score1): array
{
    $r1 = ratingGet($p1, $game);
    $r2 = ratingGet($p2, $game);
    $expected1 = 1 / (1 + 10 ** (($r2['rating'] - $r1['rating']) / 400));
    // K plus élevé pendant les 10 premières parties : le classement se stabilise vite
    $k1 = $r1['games'] < 10 ? 40 : 24;
    $k2 = $r2['games'] < 10 ? 40 : 24;
    $d1 = (int) round($k1 * ($score1 - $expected1));
    $d2 = (int) round($k2 * ((1 - $score1) - (1 - $expected1)));

    foreach ([[$p1, $d1, $score1], [$p2, $d2, 1 - $score1]] as [$uid, $delta, $score]) {
        getDB()->execute(
            'INSERT INTO ratings (user_id, game_type, rating, peak, games, wins, losses, draws)
             VALUES (?, ?, ?, ?, 1, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rating = rating + ?, peak = GREATEST(peak, rating), games = games + 1,
                wins = wins + VALUES(wins), losses = losses + VALUES(losses), draws = draws + VALUES(draws)',
            [$uid, $game, 1200 + $delta, max(1200, 1200 + $delta),
             $score === 1.0 ? 1 : 0, $score === 0.0 ? 1 : 0, $score === 0.5 ? 1 : 0, $delta]
        );
    }
    return [$p1 => $d1, $p2 => $d2];
}

function ratingLeaderboard(string $game, int $limit = 50): array
{
    return getDB()->fetchAll(
        'SELECT u.id, u.username, r.rating, r.peak, r.games, r.wins, r.losses, r.draws
         FROM ratings r JOIN users u ON u.id = r.user_id
         WHERE r.game_type = ? AND r.games > 0
         ORDER BY r.rating DESC, r.games DESC LIMIT ' . max(1, min(100, $limit)),
        [$game]
    );
}

/** Grade de marin selon l'ELO */
function ratingRank(int $rating): array
{
    $ranks = [
        [1700, 'Amiral', 'seal-gold'],
        [1500, 'Capitaine', ''],
        [1350, 'Second', 'seal-sea'],
        [1200, 'Quartier-maître', 'seal-green'],
        [0, 'Mousse', 'seal-ink'],
    ];
    foreach ($ranks as [$min, $label, $class]) {
        if ($rating >= $min) {
            return ['label' => $label, 'class' => $class];
        }
    }
    return ['label' => 'Mousse', 'class' => 'seal-ink'];
}

// ------------------------------------------------------------
// Fil d'activité (accueil)
// ------------------------------------------------------------

function activityFeed(int $limit = 8): array
{
    $db = getDB();
    $games = gameRegistry();
    $items = [];

    $wins = $db->fetchAll(
        'SELECT sh.game_type, sh.score, sh.created_at, u.username
         FROM score_history sh JOIN users u ON u.id = sh.user_id
         WHERE sh.won = 1 ORDER BY sh.id DESC LIMIT ' . $limit
    );
    foreach ($wins as $w) {
        $g = $games[$w['game_type']]['name'] ?? $w['game_type'];
        $text = $w['game_type'] === 'poker'
            ? 'a raflé un pot de <b>' . number_format((int) $w['score'], 0, ',', ' ') . ' $</b>'
            : 'a gagné à <b>' . e($g) . '</b>';
        $items[] = ['user' => $w['username'], 'html' => $text, 'at' => $w['created_at']];
    }

    $seals = $db->fetchAll(
        'SELECT a.name, ua.unlocked_at, u.username
         FROM user_achievements ua JOIN achievements a ON a.id = ua.achievement_id JOIN users u ON u.id = ua.user_id
         ORDER BY ua.unlocked_at DESC LIMIT ' . $limit
    );
    foreach ($seals as $s) {
        $items[] = ['user' => $s['username'], 'html' => 'a reçu le sceau <b>' . e($s['name']) . '</b>', 'at' => $s['unlocked_at']];
    }

    usort($items, fn ($a, $b) => strcmp($b['at'], $a['at']));
    return array_slice($items, 0, $limit);
}
