<?php
$db = getDB();
$games = gameRegistry();

$counts = [
    'users'    => (int) $db->value('SELECT COUNT(*) FROM users'),
    'games'    => (int) $db->value('SELECT COUNT(*) FROM score_history'),
    'messages' => (int) $db->value('SELECT COUNT(*) FROM chat_messages'),
    'online'   => (int) $db->value('SELECT COUNT(*) FROM user_activity WHERE last_seen > NOW() - INTERVAL 5 MINUTE'),
    'duels'    => (int) $db->value("SELECT COUNT(*) FROM multiplayer_rooms WHERE status = 'playing'"),
    'daily'    => (int) $db->value('SELECT COUNT(DISTINCT user_id) FROM daily_results WHERE day = ?', [dailyDay()]),
    'banned'   => (int) $db->value('SELECT COUNT(*) FROM users WHERE banned_until > NOW()'),
];
$lastLog = adminLogEntries(5);

$recentUsers = $db->fetchAll('SELECT id, username, created_at, last_login FROM users ORDER BY id DESC LIMIT 10');
$recentGames = $db->fetchAll(
    'SELECT sh.game_type, sh.score, sh.won, sh.created_at, u.username
     FROM score_history sh JOIN users u ON u.id = sh.user_id
     ORDER BY sh.id DESC LIMIT 20'
);
?>
<div class="container">
    <?php view('partials/admin-head', ['title' => 'Tableau de bord', 'hand' => 'la vigie voit tout, capitaine.', 'current' => 'admin']) ?>

    <div class="stats-grid">
        <div class="stat-box"><h3><?= $counts['users'] ?></h3><p>Utilisateurs inscrits</p></div>
        <div class="stat-box"><h3><?= $counts['online'] ?></h3><p>En ligne (5 min)</p></div>
        <div class="stat-box"><h3><?= $counts['games'] ?></h3><p>Parties jouées</p></div>
        <div class="stat-box"><h3><?= $counts['messages'] ?></h3><p>Messages en taverne</p></div>
        <div class="stat-box"><h3><?= $counts['duels'] ?></h3><p>Duels en cours</p></div>
        <div class="stat-box"><h3><?= $counts['daily'] ?></h3><p>Défi du jour (joueurs)</p></div>
        <div class="stat-box"><h3><?= $counts['banned'] ?></h3><p>Consignés à quai</p></div>
    </div>

    <div class="admin-section">
        <h2>Derniers inscrits</h2>
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th>ID</th><th>Pseudo</th><th>Inscription</th><th>Dernière connexion</th></tr></thead>
                <tbody>
                <?php foreach ($recentUsers as $u): ?>
                    <tr>
                        <td><?= (int) $u['id'] ?></td>
                        <td><a href="/?page=profile&amp;user=<?= urlencode($u['username']) ?>"><?= e($u['username']) ?></a></td>
                        <td><?= date('d/m/Y H:i', strtotime($u['created_at'])) ?></td>
                        <td><?= $u['last_login'] ? date('d/m/Y H:i', strtotime($u['last_login'])) : '<span class="muted">Jamais</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recentUsers): ?>
                    <tr><td colspan="4" class="text-center muted">Aucun utilisateur.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($lastLog): ?>
        <div class="admin-section">
            <h2>Journal de bord <a href="/?page=admin-manage&amp;tab=log" class="btn btn-sm" style="float:right">Tout voir</a></h2>
            <div class="activity-list">
                <?php foreach ($lastLog as $l): ?>
                    <div class="activity-item">
                        <span class="activity-user"><?= e($l['admin_name'] ?? '—') ?></span>
                        <span class="badge <?= in_array($l['action'], ['ban', 'delete_user'], true) ? 'badge-danger' : 'badge-sea' ?>"><?= e(adminActionLabel($l['action'])) ?></span>
                        <?php if ($l['target_name']): ?><strong><?= e($l['target_name']) ?></strong><?php endif; ?>
                        <span class="muted"><?= e($l['details']) ?></span>
                        <span class="activity-time"><?= timeAgo($l['created_at']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="admin-section">
        <h2>Activité récente</h2>
        <div class="activity-list">
            <?php foreach ($recentGames as $g): ?>
                <?php $info = $games[$g['game_type']] ?? ['name' => $g['game_type']]; ?>
                <div class="activity-item">
                    <span class="activity-user"><?= e($g['username']) ?></span>
                    a joué à <strong><?= e($info['name']) ?></strong>
                    <?php if ($g['won']): ?><span class="badge badge-success">Victoire</span><?php endif; ?>
                    <span><?= $g['game_type'] === 'poker' ? 'Gain : ' . (int) $g['score'] . ' $' : 'Score : ' . (int) $g['score'] ?></span>
                    <span class="activity-time"><?= timeAgo($g['created_at']) ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$recentGames): ?>
                <p class="text-center muted">Aucune activité récente.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
