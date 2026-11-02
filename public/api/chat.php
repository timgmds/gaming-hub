<?php
/**
 * API du salon de discussion
 *   GET  ?after=ID  → nouveaux messages (les 50 derniers si after=0) + joueurs en ligne
 *   POST {message}  → envoie un message
 */

require dirname(__DIR__, 2) . '/src/api.php';

apiBoot();
$db = getDB();
$userId = getUserId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    apiRequirePost();

    // Anti-spam : 1,5 s minimum entre deux messages
    if (microtime(true) - ($_SESSION['last_msg_time'] ?? 0) < 1.5) {
        apiFail('Doucement ! Ne spammez pas.', 429);
    }

    $message = trim((string) (apiInput()['message'] ?? ''));
    if ($message === '' || mb_strlen($message) > 500) {
        apiFail('Message vide ou trop long (500 caractères max).');
    }

    $_SESSION['last_msg_time'] = microtime(true);
    apiReleaseSession();

    // Stocké brut, échappé à l'affichage
    $id = $db->insert('INSERT INTO chat_messages (user_id, message) VALUES (?, ?)', [$userId, $message]);

    // Ne garde que les 500 derniers messages (remplace l'ancien trigger SQL)
    if ($id % 50 === 0) {
        $db->execute('DELETE FROM chat_messages WHERE id <= ?', [$id - 500]);
    }

    apiOk(['id' => $id]);
}

apiReleaseSession();
$after = max(0, (int) ($_GET['after'] ?? 0));

$messages = $db->fetchAll(
    'SELECT m.id, m.message, m.user_id, m.created_at, u.username
     FROM chat_messages m
     JOIN users u ON u.id = m.user_id
     WHERE m.id > ?
     ORDER BY m.id DESC
     LIMIT 50',
    [$after]
);

$messages = array_map(function ($m) use ($userId) {
    return [
        'id'       => (int) $m['id'],
        'username' => $m['username'],
        'message'  => $m['message'],
        'is_me'    => (int) $m['user_id'] === $userId,
        'time'     => date('H:i', strtotime($m['created_at'])),
    ];
}, array_reverse($messages));

$online = $db->fetchAll(
    'SELECT u.username FROM user_activity a JOIN users u ON u.id = a.user_id
     WHERE a.last_seen > NOW() - INTERVAL 5 MINUTE
     ORDER BY u.username'
);

apiOk([
    'messages' => $messages,
    'online'   => array_column($online, 'username'),
]);
