<?php
/**
 * Notifications du joueur
 *   GET  ?count=1          → {unread}
 *   GET                    → {unread, items: [...]}
 *   POST ?action=read      {id?}   (sans id : tout marquer comme lu)
 *   POST ?action=clear             (supprime les notifications lues)
 */

require dirname(__DIR__, 2) . '/src/api.php';

apiBoot();
apiReleaseSession();
$userId = getUserId();
$db = getDB();
$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $unread = unreadNotifications($userId);
    if (!empty($_GET['count'])) {
        // Dernière notification non lue (pour afficher un toast côté client)
        $last = $db->fetch('SELECT id FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY id DESC LIMIT 1', [$userId]);
        $latest = null;
        if ($last && (int) $last['id'] > (int) ($_GET['since'] ?? PHP_INT_MAX)) {
            $latest = listNotifications($userId, 1)[0] ?? null;
        }
        apiOk(['unread' => $unread, 'last_id' => $last ? (int) $last['id'] : 0, 'latest' => $latest]);
    }
    apiOk(['unread' => $unread, 'items' => listNotifications($userId)]);
}

apiRequirePost();
$in = apiInput();

if ($action === 'read') {
    $id = (int) ($in['id'] ?? 0);
    if ($id > 0) {
        $db->execute('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [$id, $userId]);
    } else {
        $db->execute('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$userId]);
    }
    apiOk(['unread' => unreadNotifications($userId)]);
}

if ($action === 'clear') {
    $db->execute('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$userId]);
    apiOk();
}

apiFail('Action inconnue.', 404);
