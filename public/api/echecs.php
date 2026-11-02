<?php
/**
 * API Échecs en ligne (coups vérifiés par le serveur, ELO)
 *   POST ?action=find_public | create_private
 *   POST ?action=join_private {code}
 *   GET  ?action=sync&room_id=X
 *   POST ?action=move  {room_id, uci}        ex. « e2e4 », « e7e8q »
 *   POST ?action=draw  {room_id, op: offer|accept|decline}
 *   POST ?action=resign | claim | leave {room_id}
 */

require dirname(__DIR__, 2) . '/src/api.php';

const CHESS_GAME = 'echecs';

apiBoot();
apiReleaseSession();

$db = getDB();
$userId = getUserId();
$action = $_GET['action'] ?? '';

function chessColorOf(array $state, int $userId): string
{
    return (int) ($state['white'] ?? 0) === $userId ? 'w' : 'b';
}

if ($action === 'sync') {
    $room = roomFetch($db, CHESS_GAME, (int) ($_GET['room_id'] ?? 0), $userId);
    if (!$room) {
        apiFail('Partie introuvable.', 404);
    }
    $state = roomTouch($db, $room, $userId) + chessInitialState();
    $game = Chess::fromFen($state['fen']);
    apiOk(roomPublicInfo($room, $state, $userId) + [
        'fen'        => $state['fen'],
        'moves'      => $state['moves'],
        'last'       => $state['last'],
        'my_color'   => $state['white'] ? chessColorOf($state, $userId) : null,
        'in_check'   => $room['status'] === 'playing' && $game->inCheck(),
        'draw_offer' => $state['draw_offer'] ? ((int) $state['draw_offer'] === $userId ? 'mine' : 'theirs') : null,
    ]);
}

apiRequirePost();
$in = apiInput();

if ($action === 'find_public' || $action === 'create_private') {
    $result = $db->transaction(function (Database $db) use ($userId, $action) {
        if ($action === 'find_public') {
            return roomFindPublic($db, CHESS_GAME, $userId, chessInitialState(), 'chessInit');
        }
        roomCleanupMine($db, CHESS_GAME, $userId);
        return roomCreate($db, CHESS_GAME, $userId, false, chessInitialState());
    });
    apiOk($result);
}

if ($action === 'join_private') {
    $code = strtoupper(trim((string) ($in['code'] ?? '')));
    apiOk($db->transaction(fn (Database $db) => roomJoinCode($db, CHESS_GAME, $code, $userId, 'chessInit')));
}

$roomId = (int) ($in['room_id'] ?? 0);

/** Charge la salle verrouillée et vérifie qu'elle est en cours */
function chessPlayingRoom(Database $db, int $roomId, int $userId): array
{
    $room = roomFetch($db, CHESS_GAME, $roomId, $userId, true);
    if (!$room) apiFail('Partie introuvable.', 404);
    if ($room['status'] !== 'playing') apiFail('La partie est terminée.');
    return $room;
}

if ($action === 'move') {
    $uci = strtolower(trim((string) ($in['uci'] ?? '')));
    $result = $db->transaction(function (Database $db) use ($roomId, $userId, $uci) {
        $room = chessPlayingRoom($db, $roomId, $userId);
        if ((int) $room['current_turn'] !== $userId) apiFail("Ce n'est pas ton tour.");

        $state = roomState($room) + chessInitialState();
        $game = Chess::fromFen($state['fen']);
        if ($game->turn !== chessColorOf($state, $userId)) apiFail("Ce n'est pas ta couleur.");

        $move = $game->play($uci);
        if (!$move) apiFail('Coup illégal.');

        $key = $game->positionKey();
        $state['positions'][$key] = ($state['positions'][$key] ?? 0) + 1;
        $state['fen'] = $game->fen();
        $state['moves'][] = $move['uci'];
        $state['last'] = [Chess::name($move['from']), Chess::name($move['to'])];
        $state['draw_offer'] = null;
        $state['seen'][$userId] = time();

        $opponent = roomOpponentId($room, $userId);
        $db->execute(
            'UPDATE multiplayer_rooms SET game_state = ?, current_turn = ?, last_move = NOW() WHERE id = ?',
            [json_encode($state), $opponent, $roomId]
        );
        $room['game_state'] = json_encode($state);

        $status = $game->status();
        if ($status === 'playing' && $state['positions'][$key] >= 3) {
            $status = 'repetition';
        }
        if ($status === 'checkmate') {
            roomFinish($db, $room, $userId, 'checkmate');
        } elseif ($status !== 'playing') {
            roomFinish($db, $room, null, $status);
        }
        return ['status' => $status];
    });
    apiOk($result);
}

if ($action === 'draw') {
    $op = (string) ($in['op'] ?? '');
    $db->transaction(function (Database $db) use ($roomId, $userId, $op) {
        $room = chessPlayingRoom($db, $roomId, $userId);
        $state = roomState($room) + chessInitialState();
        $offer = $state['draw_offer'] ? (int) $state['draw_offer'] : null;

        if ($op === 'offer') {
            if ($offer === $userId) apiFail('Proposition déjà envoyée.');
            $state['draw_offer'] = $userId;
            roomSaveState($db, $roomId, $state);
        } elseif ($op === 'accept' && $offer && $offer !== $userId) {
            roomFinish($db, $room, null, 'agreement');
        } elseif ($op === 'decline' && $offer && $offer !== $userId) {
            $state['draw_offer'] = null;
            roomSaveState($db, $roomId, $state);
        } else {
            apiFail('Aucune proposition de nulle en cours.');
        }
    });
    apiOk();
}

if ($action === 'resign') {
    $db->transaction(function (Database $db) use ($roomId, $userId) {
        $room = chessPlayingRoom($db, $roomId, $userId);
        roomFinish($db, $room, roomOpponentId($room, $userId), 'resign');
    });
    apiOk();
}

if ($action === 'claim') {
    $db->transaction(function (Database $db) use ($roomId, $userId) {
        $room = chessPlayingRoom($db, $roomId, $userId);
        if (roomOpponentAway($room, roomState($room), $userId) < ROOM_AWAY_SECONDS) apiFail('Ton adversaire est encore là.');
        roomFinish($db, $room, $userId, 'abandon');
    });
    apiOk();
}

if ($action === 'leave') {
    $soft = !empty($in['soft']);
    $db->transaction(function (Database $db) use ($roomId, $userId, $soft) {
        $room = roomFetch($db, CHESS_GAME, $roomId, $userId, true);
        if ($room) {
            roomLeave($db, $room, $userId, !$soft);
        }
    });
    apiOk();
}

apiFail('Action inconnue.', 404);
