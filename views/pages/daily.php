<?php
$userId = getUserId();
$games = gameRegistry();
$mine = dailyResultsOf($userId);
$streak = dailyStreak($userId);
$players = dailyParticipants();
$tab = isset(dailyGames()[$_GET['game'] ?? '']) ? $_GET['game'] : 'wordle';
$board = dailyLeaderboard($tab);

// Temps restant avant le prochain défi
$secondsLeft = strtotime('tomorrow') - time();

/** Résultat lisible d'une ligne de classement quotidien */
function dailyResultLabel(string $game, array $r): string
{
    if (!$r['won']) {
        return 'Échec';
    }
    if ($game === 'wordle') {
        return $r['attempts'] . ' essai' . ($r['attempts'] > 1 ? 's' : '');
    }
    return sprintf('%d:%02d', intdiv((int) $r['duration'], 60), $r['duration'] % 60);
}
?>
<div class="container">
    <div class="page-head">
        <div>
            <p class="eyebrow">Défi n°<?= dailyNumber() ?> · <?= e(date('d/m/Y')) ?></p>
            <h1 class="title-underline">Défi du jour</h1>
            <p class="hand">la même grille pour tout l'équipage, un seul essai. Le meilleur gagne le respect du port.</p>
        </div>
        <div class="stat-chips" style="min-width:300px">
            <div class="stat-chip"><strong><?= count($mine) ?>/3</strong><span>relevés</span></div>
            <div class="stat-chip"><strong><?= $streak ?>🔥</strong><span>jours de suite</span></div>
            <div class="stat-chip"><strong id="countdown"><?= gmdate('H:i', $secondsLeft) ?></strong><span>avant le suivant</span></div>
        </div>
    </div>

    <div class="games-list mb-1" style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr))">
        <?php foreach (dailyGames() as $g => $d): ?>
            <?php $res = $mine[$g] ?? null; ?>
            <div class="game-card" style="cursor:default">
                <?php if ($res): ?>
                    <span class="tag badge <?= $res['won'] ? 'badge-success' : 'badge-red' ?>"><?= $res['won'] ? 'Réussi' : 'Raté' ?></span>
                <?php endif; ?>
                <div class="game-card-art"><?= art($games[$g]['art'], '') ?></div>
                <div class="game-card-body">
                    <p class="eyebrow"><?= e($games[$g]['name']) ?></p>
                    <h3><?= e($d['label']) ?></h3>
                    <p><?= e($d['hint']) ?></p>
                    <?php if ($res): ?>
                        <p class="hand" style="font-size:1.25rem">ton résultat : <?= e(dailyResultLabel($g, $res)) ?></p>
                        <a href="/?page=daily&amp;game=<?= $g ?>" class="btn btn-sm mt-1">Voir le classement</a>
                    <?php else: ?>
                        <a href="/?page=<?= e($games[$g]['page']) ?>&amp;daily=1" class="btn btn-primary btn-block mt-1">Relever le défi</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card mt-2">
        <div class="card-head">
            <h2>Classement du jour</h2>
            <span class="muted"><?= $players ?> pirate<?= $players > 1 ? 's' : '' ?> en lice</span>
        </div>
        <nav class="pills mb-1">
            <?php foreach (dailyGames() as $g => $d): ?>
                <a href="/?page=daily&amp;game=<?= $g ?>" class="pill <?= $tab === $g ? 'active' : '' ?>"><?= e($games[$g]['name']) ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if (!$board): ?>
            <div class="empty-state">
                <div style="width:70px;margin:0 auto 1rem"><?= art('bottle', '') ?></div>
                <p class="hand">personne n'a encore relevé ce défi… la première place est à prendre !</p>
            </div>
        <?php else: ?>
            <div class="lb-list">
                <?php foreach ($board as $i => $r): ?>
                    <div class="lb-row <?= (int) $r['id'] === $userId ? 'me' : '' ?>">
                        <span class="rank"><?= [1 => '🥇', 2 => '🥈', 3 => '🥉'][$i + 1] ?? $i + 1 ?></span>
                        <?= avatar($r['username']) ?>
                        <span class="who"><strong><?= e($r['username']) ?></strong><small><?= $r['won'] ? 'réussi' : 'pas cette fois' ?></small></span>
                        <span class="val"><?= e(dailyResultLabel($tab, $r)) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    let left = <?= (int) $secondsLeft ?>;
    const el = document.getElementById('countdown');
    setInterval(() => {
        left = Math.max(0, left - 1);
        if (left === 0) return location.reload();
        el.textContent = String(Math.floor(left / 3600)).padStart(2, '0') + ':' + String(Math.floor(left % 3600 / 60)).padStart(2, '0');
    }, 1000);
})();
</script>
