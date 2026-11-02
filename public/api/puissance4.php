<?php
/**
 * API Puissance 4 en ligne
 *   POST ?action=find_public | create_private
 *   POST ?action=join_private {code}
 *   GET  ?action=sync&room_id=X
 *   POST ?action=play  {room_id, col}
 *   POST ?action=leave {room_id, soft?}   (soft : ne quitte que les salles en attente)
 *   POST ?action=claim {room_id}          (adversaire absent depuis 45 s : victoire)
 */

require dirname(__DIR__, 2) . '/src/api.php';

const P4_GAME = 'puissance4';

apiBoot();
apiReleaseSession();

$db = getDB();
$userId = getUserId();
$action = $_GET['action'] ?? '';

if ($action === 'sync') {
    $room = roomFetch($db, P4_GAME, (int) ($_GET['room_id'] ?? 0), $userId);
    if (!$room) {
        apiFail('Partie introuvable.', 404);
    }
    $state = roomTouch($db, $room, $userId);
    $board = p4Board($state);
    $winLine = [];
    if ($room['status'] === 'finished' && $room['winner_id']) {
        $winLine = p4WinningLine($board, (int) $room['winner_id'] === (int) $room['player1_id'] ? 1 : 2);
    }
    apiOk(roomPublicInfo($room, $state, $userId) + [
        'board'    => $board,
        'my_color' => (int) $room['player1_id'] === $userId ? 1 : 2,
        'last'     => $state['last'] ?? null,
        'win_line' => $winLine,
    ]);
}

apiRequirePost();
$in = apiInput();

if ($action === 'find_public' || $action === 'create_private') {
    $result = $db->transaction(function (Database $db) use ($userId, $action) {
        if ($action === 'find_public') {
            return roomFindPublic($db, P4_GAME, $userId, ['board' => p4EmptyBoard()], 'p4Init');
        }
        roomCleanupMine($db, P4_GAME, $userId);
        return roomCreate($db, P4_GAME, $userId, false, ['board' => p4EmptyBoard()]);
    });
    apiOk($result);
}

if ($action === 'join_private') {
    $code = strtoupper(trim((string) ($in['code'] ?? '')));
    apiOk($db->transaction(fn (Database $db) => roomJoinCode($db, P4_GAME, $code, $userId, 'p4Init')));
}

$roomId = (int) ($in['room_id'] ?? 0);

if ($action === 'play') {
    $col = (int) ($in['col'] ?? -1);
    if ($col < 0 || $col >= P4_COLS) {
        apiFail('Colonne invalide.');
    }

    $db->transaction(function (Database $db) use ($roomId, $userId, $col) {
        $room = roomFetch($db, P4_GAME, $roomId, $userId, true);
        if (!$room) apiFail('Partie introuvable.', 404);
        if ($room['status'] !== 'playing') apiFail('La partie est terminée.');
        if ((int) $room['current_turn'] !== $userId) apiFail("Ce n'est pas ton tour.");

        $state = roomState($room);
        $board = p4Board($state);
        $color = (int) $room['player1_id'] === $userId ? 1 : 2;

        $placedRow = -1;
        for ($r = P4_ROWS - 1; $r >= 0; $r--) {
            if ($board[$r][$col] === 0) {
                $board[$r][$col] = $color;
                $placedRow = $r;
                break;
            }
        }
        if ($placedRow < 0) apiFail('Colonne pleine.');

        unset($state[0]); // ancien format
        $state['board'] = $board;
        $state['last'] = [$placedRow, $col];
        $state['seen'][$userId] = time();
        $opponent = roomOpponentId($room, $userId);
        $db->execute(
            'UPDATE multiplayer_rooms SET game_state = ?, current_turn = ?, last_move = NOW() WHERE id = ?',
            [json_encode($state), $opponent, $roomId]
        );
        $room['game_state'] = json_encode($state);

        if (p4WinningLine($board, $color)) {
            roomFinish($db, $room, $userId, 'connect4');
        } elseif (!in_array(0, $board[0], true)) {
            roomFinish($db, $room, null, 'full'); // grille pleine : match nul
        }
    });
    apiOk();
}

if ($action === 'claim') {
    $db->transaction(function (Database $db) use ($roomId, $userId) {
        $room = roomFetch($db, P4_GAME, $roomId, $userId, true);
        if (!$room || $room['status'] !== 'playing') apiFail('Partie introuvable.');
        if (roomOpponentAway($room, roomState($room), $userId) < ROOM_AWAY_SECONDS) apiFail('Ton adversaire est encore là.');
        roomFinish($db, $room, $userId, 'abandon');
    });
    apiOk();
}

if ($action === 'leave') {
    $soft = !empty($in['soft']);
    $db->transaction(function (Database $db) use ($roomId, $userId, $soft) {
        $room = roomFetch($db, P4_GAME, $roomId, $userId, true);
        if ($room) {
            roomLeave($db, $room, $userId, !$soft);
        }
    });
    apiOk();
}

apiFail('Action inconnue.', 404);
