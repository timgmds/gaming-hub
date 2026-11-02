<?php
/**
 * Salles de duel en ligne (Puissance 4, Échecs) : création, matchmaking,
 * codes privés, abandon, fin de partie (stats + ELO + historique).
 * La logique propre à chaque jeu (plateau, coups) reste dans son API.
 */

/** Délai sans nouvelles d'un joueur avant que l'adversaire puisse réclamer la victoire */
const ROOM_AWAY_SECONDS = 45;

function roomGenerateCode(Database $db): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sans 0/O ni 1/I
    do {
        $code = '';
        for ($i = 0; $i < 5; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
    } while ($db->value('SELECT 1 FROM multiplayer_rooms WHERE room_code = ?', [$code]));
    return $code;
}

function roomCreate(Database $db, string $game, int $userId, bool $public, array $state): array
{
    $code = $public ? null : roomGenerateCode($db);
    $state['seen'] = [$userId => time()];
    $id = $db->insert(
        "INSERT INTO multiplayer_rooms (game_type, room_code, is_public, status, player1_id, current_turn, game_state)
         VALUES (?, ?, ?, 'waiting', ?, ?, ?)",
        [$game, $code, $public ? 1 : 0, $userId, $userId, json_encode($state)]
    );
    return ['room_id' => $id, 'code' => $code];
}

function roomState(array $room): array
{
    $state = json_decode($room['game_state'] ?? '', true);
    return is_array($state) ? $state : [];
}

function roomSaveState(Database $db, int $roomId, array $state): void
{
    $db->execute('UPDATE multiplayer_rooms SET game_state = ? WHERE id = ?', [json_encode($state), $roomId]);
}

/** Salle d'un joueur (avec les pseudos), éventuellement verrouillée */
function roomFetch(Database $db, string $game, int $roomId, int $userId, bool $lock = false): ?array
{
    return $db->fetch(
        'SELECT r.*, u1.username AS p1_name, u2.username AS p2_name
         FROM multiplayer_rooms r
         JOIN users u1 ON u1.id = r.player1_id
         LEFT JOIN users u2 ON u2.id = r.player2_id
         WHERE r.id = ? AND r.game_type = ? AND (r.player1_id = ? OR r.player2_id = ?)' . ($lock ? ' FOR UPDATE' : ''),
        [$roomId, $game, $userId, $userId]
    );
}

function roomOpponentId(array $room, int $userId): int
{
    return (int) $room['player1_id'] === $userId ? (int) $room['player2_id'] : (int) $room['player1_id'];
}

/** Marque le joueur comme présent (au plus toutes les 5 s) ; renvoie l'état éventuellement mis à jour */
function roomTouch(Database $db, array $room, int $userId): array
{
    $state = roomState($room);
    if (time() - (int) ($state['seen'][$userId] ?? 0) >= 5) {
        $db->transaction(function (Database $db) use ($room, $userId, &$state) {
            $fresh = $db->fetch('SELECT game_state FROM multiplayer_rooms WHERE id = ? FOR UPDATE', [$room['id']]);
            if ($fresh) {
                $state = roomState($fresh);
                $state['seen'][$userId] = time();
                roomSaveState($db, (int) $room['id'], $state);
            }
        });
    }
    return $state;
}

/** Secondes depuis le dernier signe de vie de l'adversaire */
function roomOpponentAway(array $room, array $state, int $userId): int
{
    $opp = roomOpponentId($room, $userId);
    if (!$opp) {
        return 0;
    }
    $seen = (int) ($state['seen'][$opp] ?? 0);
    $since = $seen ?: strtotime($room['last_move']);
    return max(0, time() - $since);
}

/** Démarre la partie quand le 2e joueur arrive */
function roomStart(Database $db, array $room, int $joinerId, callable $initState): void
{
    $state = roomState($room);
    $state['seen'][$joinerId] = time();
    $state = $initState($state, (int) $room['player1_id'], $joinerId);
    $db->execute(
        "UPDATE multiplayer_rooms SET player2_id = ?, status = 'playing', current_turn = ?, game_state = ?, last_move = NOW() WHERE id = ?",
        [$joinerId, $state['first_turn'] ?? (int) $room['player1_id'], json_encode($state), $room['id']]
    );
    $creator = (int) $room['player1_id'];
    notify($creator, 'match_start', [
        'game' => $room['game_type'],
        'room_id' => (int) $room['id'],
        'from' => getUsername(),
    ]);
}

/**
 * Fin de partie : statut, stats des deux joueurs, ELO, historique, sceaux.
 * Retourne les variations d'ELO [userId => delta].
 */
function roomFinish(Database $db, array $room, ?int $winnerId, string $reason = ''): array
{
    $game = $room['game_type'];
    $p1 = (int) $room['player1_id'];
    $p2 = (int) $room['player2_id'];
    $isDraw = $winnerId === null;

    $state = roomState($room);
    $state['reason'] = $reason;
    $db->execute(
        "UPDATE multiplayer_rooms SET status = 'finished', winner_id = ?, is_draw = ?, current_turn = NULL, game_state = ? WHERE id = ?",
        [$winnerId, $isDraw ? 1 : 0, json_encode($state), $room['id']]
    );

    $deltas = [];
    if ($p1 && $p2) {
        $score1 = $isDraw ? 0.5 : ($winnerId === $p1 ? 1.0 : 0.0);
        $deltas = ratingApply($game, $p1, $p2, $score1);
        $state['elo'] = $deltas;
        roomSaveState($db, (int) $room['id'], $state);

        foreach ([$p1, $p2] as $pid) {
            $won = $pid === $winnerId;
            recordGameResult($pid, $game, $won, $won ? 1000 : ($isDraw ? 300 : 0), max(0, time() - strtotime($room['created_at'])));
            checkAchievements($pid, ['event' => 'online_result', 'game' => $game, 'won' => $won]);
        }
        $db->insert(
            'INSERT INTO match_history_multi (game_type, player1_id, player2_id, winner_id) VALUES (?, ?, ?, ?)',
            [$game, $p1, $p2, $winnerId]
        );
    }
    return $deltas;
}

/** Quitter : salle supprimée si personne n'avait rejoint, sinon abandon */
function roomLeave(Database $db, array $room, int $userId, bool $forfeit = true): void
{
    if ($room['status'] === 'waiting') {
        $db->execute('DELETE FROM multiplayer_rooms WHERE id = ?', [$room['id']]);
    } elseif ($room['status'] === 'playing' && $forfeit) {
        roomFinish($db, $room, roomOpponentId($room, $userId), 'resign');
    }
}

/** Avant de chercher une partie : abandonne ses anciennes parties de ce jeu */
function roomCleanupMine(Database $db, string $game, int $userId): void
{
    $rooms = $db->fetchAll(
        "SELECT * FROM multiplayer_rooms
         WHERE game_type = ? AND status IN ('waiting','playing') AND (player1_id = ? OR player2_id = ?)
         FOR UPDATE",
        [$game, $userId, $userId]
    );
    foreach ($rooms as $room) {
        roomLeave($db, $room, $userId);
    }
}

/** Partie publique : rejoint la plus ancienne salle en attente ou en crée une */
function roomFindPublic(Database $db, string $game, int $userId, array $initialState, callable $initState): array
{
    roomCleanupMine($db, $game, $userId);
    $room = $db->fetch(
        "SELECT * FROM multiplayer_rooms
         WHERE game_type = ? AND is_public = 1 AND status = 'waiting' AND player1_id <> ?
         ORDER BY created_at ASC LIMIT 1 FOR UPDATE",
        [$game, $userId]
    );
    if ($room) {
        roomStart($db, $room, $userId, $initState);
        return ['room_id' => (int) $room['id']];
    }
    return roomCreate($db, $game, $userId, true, $initialState);
}

function roomJoinCode(Database $db, string $game, string $code, int $userId, callable $initState): array
{
    $room = $db->fetch('SELECT * FROM multiplayer_rooms WHERE room_code = ? AND game_type = ? FOR UPDATE', [$code, $game]);
    if ($room && ((int) $room['player1_id'] === $userId || (int) $room['player2_id'] === $userId)) {
        return ['room_id' => (int) $room['id']]; // sa propre salle
    }
    if (!$room || $room['status'] !== 'waiting') {
        apiFail('Code invalide ou partie déjà complète.');
    }
    roomStart($db, $room, $userId, $initState);
    return ['room_id' => (int) $room['id']];
}

/** Infos communes renvoyées par « sync » */
function roomPublicInfo(array $room, array $state, int $userId): array
{
    $isP1 = (int) $room['player1_id'] === $userId;
    $opp = roomOpponentId($room, $userId);
    return [
        'status'        => $room['status'],
        'code'          => $room['room_code'],
        'my_turn'       => $room['status'] === 'playing' && (int) $room['current_turn'] === $userId,
        'opponent'      => $isP1 ? ($room['p2_name'] ?? null) : $room['p1_name'],
        'opponent_elo'  => $opp ? ratingGet($opp, $room['game_type'])['rating'] : null,
        'my_elo'        => ratingGet($userId, $room['game_type'])['rating'],
        'winner'        => $room['winner_id'] === null ? null : ((int) $room['winner_id'] === $userId ? 'me' : 'opponent'),
        'is_draw'       => (bool) $room['is_draw'],
        'reason'        => $state['reason'] ?? '',
        'elo_delta'     => isset($state['elo'][$userId]) ? (int) $state['elo'][$userId] : null,
        'opponent_away' => $room['status'] === 'playing' ? roomOpponentAway($room, $state, $userId) : 0,
        'can_claim'     => $room['status'] === 'playing' && roomOpponentAway($room, $state, $userId) >= ROOM_AWAY_SECONDS,
    ];
}
