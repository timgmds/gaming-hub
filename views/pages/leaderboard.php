<?php
$games = gameRegistry();
$currentUserId = getUserId();

// Onglets : les jeux + les classements ELO en ligne
$eloTabs = ['elo-echecs' => ['Échecs (ELO)', 'echecs', 'token-tower'], 'elo-puissance4' => ['Puissance 4 (ELO)', 'puissance4', 'token-anchor']];
$tab = (string) ($_GET['game'] ?? 'elo-echecs');
if (!isset($games[$tab]) && !isset($eloTabs[$tab])) {
    $tab = 'elo-echecs';
}

$isElo = isset($eloTabs[$tab]);
if ($isElo) {
    [$title, $eloGame, $artName] = $eloTabs[$tab];
    $rows = array_map(fn ($r) => $r + [
        'value' => (int) $r['rating'],
        'unit' => 'ELO',
        'sub' => ratingRank((int) $r['rating'])['label'] . ' · ' . $r['wins'] . 'V ' . $r['draws'] . 'N ' . $r['losses'] . 'D',
    ], ratingLeaderboard($eloGame, 50));
    $playLink = $eloGame === 'echecs' ? 'echecs-online' : 'puissance4-online';
} else {
    $game = $games[$tab];
    $title = $game['name'];
    $artName = $game['art'];
    $rows = array_map(fn ($r) => $r + [
        'value' => (int) $r[$game['ranking']],
        'unit' => $game['unit'],
        'sub' => $r['played'] . ' parties · ' . $r['win_rate'] . '% de victoires',
    ], getLeaderboard($tab, 50));
    $playLink = $game['page'];
}
$podium = array_slice($rows, 0, 3);
$rest = array_slice($rows, 3);
$myIndex = null;
foreach ($rows as $i => $r) {
    if ((int) $r['id'] === $currentUserId) {
        $myIndex = $i;
    }
}
?>
<div class="container">
    <div class="page-head">
        <div class="page-head-left">
            <div style="width:64px"><?= art($artName, '') ?></div>
            <div>
                <p class="eyebrow">Classement des capitaines</p>
                <h1 class="title-underline"><?= e($title) ?></h1>
                <?php if ($myIndex !== null): ?>
                    <p class="hand">tu es <?= $myIndex + 1 ?><?= $myIndex === 0 ? 'er, le pavillon flotte haut !' : 'ᵉ, accroche-toi au mât !' ?></p>
                <?php else: ?>
                    <p class="hand">ton nom n'est pas encore gravé ici…</p>
                <?php endif; ?>
            </div>
        </div>
        <a href="/?page=<?= e($playLink) ?>" class="btn btn-primary">Jouer</a>
    </div>

    <nav class="pills lb-tabs">
        <?php foreach ($eloTabs as $slug => [$label]): ?>
            <a href="/?page=leaderboard&amp;game=<?= $slug ?>" class="pill <?= $tab === $slug ? 'active' : '' ?>"><?= icon('crown') ?><?= e($label) ?></a>
        <?php endforeach; ?>
        <?php foreach ($games as $slug => $g): ?>
            <a href="/?page=leaderboard&amp;game=<?= e($slug) ?>" class="pill <?= $tab === $slug ? 'active' : '' ?>"><?= e($g['name']) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$rows): ?>
        <div class="card empty-state">
            <div style="width:120px;margin:0 auto 1rem"><?= art('chest-closed', '') ?></div>
            <h3>Aucun champion pour l'instant</h3>
            <p class="hand">le coffre attend son premier capitaine.</p>
            <a href="/?page=<?= e($playLink) ?>" class="btn btn-primary mt-1">Prendre la première place</a>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="podium">
                <?php foreach ([1, 0, 2] as $i): ?>
                    <?php if (!isset($podium[$i])) { echo '<div></div>'; continue; } $p = $podium[$i]; ?>
                    <div class="podium-place podium-<?= $i + 1 ?>">
                        <?php if ($i === 0): ?><svg class="icon crown"><use href="#i-crown"/></svg><?php endif; ?>
                        <?= avatar($p['username'], $i === 0 ? 'lg' : '') ?>
                        <a class="name" href="/?page=profile&amp;user=<?= e(urlencode($p['username'])) ?>" style="color:inherit;text-decoration:none"><?= e($p['username']) ?></a>
                        <span class="val"><?= number_format($p['value'], 0, ',', ' ') ?> <?= e($p['unit']) ?></span>
                        <div class="podium-step"><span class="seal <?= $i === 0 ? 'seal-gold' : ($i === 1 ? 'seal-sea' : '') ?>"><?= $i + 1 ?></span></div>
                    </div>
                <?php endforeach; ?>
                <div class="podium-base"></div>
            </div>

            <?php if ($rest): ?>
                <div class="lb-list">
                    <?php foreach ($rest as $j => $p): ?>
                        <div class="lb-row <?= (int) $p['id'] === $currentUserId ? 'me' : '' ?>">
                            <span class="rank"><?= $j + 4 ?></span>
                            <?= avatar($p['username']) ?>
                            <span class="who">
                                <a href="/?page=profile&amp;user=<?= e(urlencode($p['username'])) ?>" style="color:inherit;text-decoration:none"><strong><?= e($p['username']) ?></strong></a>
                                <small><?= e($p['sub']) ?></small>
                            </span>
                            <span class="val"><?= number_format($p['value'], 0, ',', ' ') ?><small><?= e($p['unit']) ?></small></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
