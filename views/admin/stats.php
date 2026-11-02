<?php
$db = getDB();
$games = gameRegistry();

// Parties par jeu
$perGame = $db->fetchAll(
    'SELECT game_type, COUNT(*) AS games, SUM(won) AS wins, COUNT(DISTINCT user_id) AS players
     FROM score_history GROUP BY game_type ORDER BY games DESC'
);
$maxGames = max(1, ...array_map('intval', array_column($perGame, 'games') ?: [0]));

// Activité des 14 derniers jours (parties + inscriptions)
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $days[$d] = ['games' => 0, 'signups' => 0];
}
foreach ($db->fetchAll('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM score_history WHERE created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY d') as $row) {
    if (isset($days[$row['d']])) $days[$row['d']]['games'] = (int) $row['n'];
}
foreach ($db->fetchAll('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM users WHERE created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY d') as $row) {
    if (isset($days[$row['d']])) $days[$row['d']]['signups'] = (int) $row['n'];
}
$maxDay = max(1, ...array_column($days, 'games'));

// Joueurs les plus actifs
$topPlayers = $db->fetchAll(
    'SELECT u.username, COUNT(*) AS games, SUM(sh.won) AS wins, SUM(sh.duration) AS time_played
     FROM score_history sh JOIN users u ON u.id = sh.user_id
     GROUP BY sh.user_id, u.username ORDER BY games DESC LIMIT 10'
);

$totals = [
    'games7'   => (int) $db->value('SELECT COUNT(*) FROM score_history WHERE created_at >= NOW() - INTERVAL 7 DAY'),
    'active7'  => (int) $db->value('SELECT COUNT(DISTINCT user_id) FROM score_history WHERE created_at >= NOW() - INTERVAL 7 DAY'),
    'signups7' => (int) $db->value('SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 7 DAY'),
    'p4online' => (int) $db->value('SELECT COUNT(*) FROM match_history_multi'),
    'poker'    => (int) $db->value('SELECT COUNT(*) FROM poker_tables'),
    'chess'    => (int) $db->value("SELECT COUNT(*) FROM match_history_multi WHERE game_type = 'echecs'"),
    'daily7'   => (int) $db->value('SELECT COUNT(*) FROM daily_results WHERE day >= CURDATE() - INTERVAL 6 DAY'),
];
?>
<div class="container">
    <?php view('partials/admin-head', ['title' => 'Statistiques', 'hand' => 'les cartes marines de la fréquentation', 'current' => 'admin-stats']) ?>

    <div class="stats-grid">
        <div class="stat-box"><h3><?= $totals['games7'] ?></h3><p>Parties (7 jours)</p></div>
        <div class="stat-box"><h3><?= $totals['active7'] ?></h3><p>Joueurs actifs (7 jours)</p></div>
        <div class="stat-box"><h3><?= $totals['signups7'] ?></h3><p>Inscriptions (7 jours)</p></div>
        <div class="stat-box"><h3><?= $totals['p4online'] ?></h3><p>Duels en ligne joués</p></div>
        <div class="stat-box"><h3><?= $totals['chess'] ?></h3><p>dont parties d'échecs</p></div>
        <div class="stat-box"><h3><?= $totals['daily7'] ?></h3><p>Défis du jour (7 jours)</p></div>
        <div class="stat-box"><h3><?= $totals['poker'] ?></h3><p>Tables de poker ouvertes</p></div>
    </div>

    <div class="admin-section">
        <h2>Parties jouées — 14 derniers jours</h2>
        <div class="columns-chart">
            <?php foreach ($days as $date => $d): ?>
                <div class="col" title="<?= date('d/m', strtotime($date)) ?> : <?= $d['games'] ?> parties, <?= $d['signups'] ?> inscriptions">
                    <span class="col-value"><?= $d['games'] ?: '' ?></span>
                    <div class="col-bar" style="height: <?= round($d['games'] / $maxDay * 100) ?>%"></div>
                    <span class="col-label"><?= date('d/m', strtotime($date)) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="admin-section">
        <h2>Popularité des jeux</h2>
        <?php if (!$perGame): ?>
            <p class="muted text-center">Aucune partie enregistrée pour l'instant.</p>
        <?php else: ?>
            <div class="bar-chart">
                <?php foreach ($perGame as $row): ?>
                    <?php $g = $games[$row['game_type']] ?? ['name' => $row['game_type']]; ?>
                    <div class="bar-row" title="<?= (int) $row['players'] ?> joueurs différents, <?= (int) $row['wins'] ?> victoires">
                        <span><?= e($g['name']) ?></span>
                        <div class="bar-track"><div class="bar-fill" style="width: <?= round($row['games'] / $maxGames * 100) ?>%"></div></div>
                        <span class="bar-value"><?= (int) $row['games'] ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="admin-section">
        <h2>Joueurs les plus actifs</h2>
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th>#</th><th>Joueur</th><th>Parties</th><th>Victoires</th><th>Temps de jeu</th></tr></thead>
                <tbody>
                <?php foreach ($topPlayers as $i => $p): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= e($p['username']) ?></strong></td>
                        <td><?= (int) $p['games'] ?></td>
                        <td><?= (int) $p['wins'] ?></td>
                        <td><?= formatDuration((int) $p['time_played']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$topPlayers): ?>
                    <tr><td colspan="5" class="text-center muted">Aucune donnée.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
