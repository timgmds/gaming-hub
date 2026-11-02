<?php
/**
 * API Poker
 *   GET  ?action=list                  → tables ouvertes
 *   GET  ?action=sync&table_id=X       → état de la table (+ fait avancer bots/timers)
 *   POST ?action=create                {name, chips, big_blind}
 *   POST ?action=join|leave|start|rebuy|add_bot  {table_id}
 *   POST ?action=kick_bot              {table_id, position}
 *   POST ?action=move                  {table_id, move, amount}
 *   POST ?action=chat                  {table_id, message}
 */

require dirname(__DIR__, 2) . '/src/api.php';
require ROOT_PATH . '/src/Poker/PokerEngine.php';

apiBoot();
apiReleaseSession();

$db = getDB();
$userId = getUserId();
$action = $_GET['action'] ?? '';

// ---------------------------------------------------------------------
// Lobby
// ---------------------------------------------------------------------

if ($action === 'list') {
    // Ménage : tables sans humain actif depuis 30 minutes
    $db->execute(
        'DELETE t FROM poker_tables t
         WHERE t.created_at < NOW() - INTERVAL 30 MINUTE
           AND NOT EXISTS (
               SELECT 1 FROM poker_players p
               WHERE p.table_id = t.id AND p.is_bot = 0 AND p.last_ping > NOW() - INTERVAL 30 MINUTE
           )'
    );

    $tables = $db->fetchAll(
        "SELECT t.id, t.name, t.current_state, t.starting_chips, t.small_blind, t.big_blind, t.max_players,
                u.username AS host_name,
                (SELECT COUNT(*) FROM poker_players p WHERE p.table_id = t.id AND p.left_table = 0) AS players_count,
                (SELECT COUNT(*) FROM poker_players p WHERE p.table_id = t.id AND p.is_bot = 1) AS bots_count,
                (SELECT COUNT(*) FROM poker_players p WHERE p.table_id = t.id AND p.user_id = ?) AS is_seated
         FROM poker_tables t
         JOIN users u ON u.id = t.host_id
         ORDER BY t.id DESC",
        [$userId]
    );
    apiOk(['tables' => $tables]);
}

if ($action === 'create') {
    apiRequirePost();
    $in = apiInput();
    $name = trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')));
    $name = mb_substr($name !== '' ? $name : 'Table de ' . getUsername(), 0, 40);
    $chips = (int) ($in['chips'] ?? 1000);
    $bigBlind = (int) ($in['big_blind'] ?? 20);

    if ($chips < 100 || $chips > 100000) {
        apiFail('Les jetons de départ doivent être entre 100 et 100 000.');
    }
    if ($bigBlind < 2 || $bigBlind > $chips / 10) {
        apiFail('La grosse blinde doit être entre 2 et un dixième du tapis de départ.');
    }
    $bigBlind -= $bigBlind % 2; // petite blinde = moitié exacte

    $tableId = $db->transaction(function (Database $db) use ($name, $userId, $chips, $bigBlind) {
        $id = $db->insert(
            'INSERT INTO poker_tables (name, host_id, starting_chips, small_blind, big_blind, min_raise, board_cards, deck)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$name, $userId, $chips, intdiv($bigBlind, 2), $bigBlind, $bigBlind, '[]', '[]']
        );
        $engine = new PokerEngine($db, $id);
        $engine->load();
        $engine->join($userId);
        return $id;
    });

    apiOk(['table_id' => $tableId]);
}

// ---------------------------------------------------------------------
// Actions sur une table
// ---------------------------------------------------------------------

$tableId = (int) ($_GET['table_id'] ?? (apiInput()['table_id'] ?? 0));
if ($tableId <= 0) {
    apiFail('Table manquante.');
}

/** Charge la table verrouillée, exécute $fn, et renvoie l'état à jour */
function withTable(Database $db, int $tableId, int $userId, callable $fn): array
{
    return $db->transaction(function (Database $db) use ($tableId, $userId, $fn) {
        $engine = new PokerEngine($db, $tableId);
        if (!$engine->load()) {
            return ['deleted' => true];
        }
        try {
            $deleted = $fn($engine);
        } catch (PokerException $e) {
            apiFail($e->getMessage());
        }
        if ($deleted === true) {
            return ['deleted' => true];
        }
        return $engine->state($userId);
    });
}

if ($action === 'sync') {
    $state = withTable($db, $tableId, $userId, function (PokerEngine $engine) use ($userId) {
        $engine->ping($userId);
        $engine->tick();
    });
    if (!empty($state['deleted'])) {
        apiOk(['deleted' => true]);
    }

    $chat = $db->fetchAll(
        "SELECT c.id, c.message, u.username, DATE_FORMAT(c.created_at, '%H:%i') AS time
         FROM poker_chat c JOIN users u ON u.id = c.user_id
         WHERE c.table_id = ? ORDER BY c.id DESC LIMIT 30",
        [$tableId]
    );
    $state['chat'] = array_reverse($chat);
    apiOk($state);
}

apiRequirePost();
$in = apiInput();

$handlers = [
    'join'     => function (PokerEngine $e) use ($userId) { $e->join($userId); },
    'leave'    => function (PokerEngine $e) use ($userId) { return $e->leave($userId); },
    'start'    => function (PokerEngine $e) use ($userId) { $e->start($userId); },
    'rebuy'    => function (PokerEngine $e) use ($userId) { $e->rebuy($userId); },
    'add_bot'  => function (PokerEngine $e) use ($userId) { $e->addBot($userId); },
    'kick_bot' => function (PokerEngine $e) use ($userId, $in) { $e->kickBot($userId, (int) ($in['position'] ?? -1)); },
    'move'     => function (PokerEngine $e) use ($userId, $in) {
        $e->act($userId, (string) ($in['move'] ?? ''), (int) ($in['amount'] ?? 0));
    },
    'chat'     => function (PokerEngine $e) use ($userId, $in) {
        if ($e->seatOf($userId) === null) {
            throw new PokerException('Asseyez-vous pour discuter.');
        }
        $e->chat($userId, (string) ($in['message'] ?? ''));
    },
];

if (!isset($handlers[$action])) {
    apiFail('Action inconnue.', 404);
}

$state = withTable($db, $tableId, $userId, $handlers[$action]);
apiOk($state);
