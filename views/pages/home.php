<?php
$userId = getUserId();
$user = currentUser();
$stats = getUserStats($userId);
$games = gameRegistry();
$byCategory = [];
foreach ($games as $slug => $game) {
    $byCategory[$game['category']][$slug] = $game;
}

$totalPlayed = array_sum(array_column($stats, 'played'));
$totalWon = array_sum(array_column($stats, 'won'));
$seals = count(array_filter(userAchievements($userId), fn ($a) => $a['unlocked_at'] !== null));
$dailyDone = dailyResultsOf($userId);
$streak = dailyStreak($userId);
$feed = activityFeed(7);
$friendsOnline = array_filter(friendsOf($userId), fn ($f) => $f['online']);

$hour = (int) date('G');
$greeting = $hour < 6 ? 'Encore debout' : ($hour < 12 ? 'Bon matin' : ($hour < 18 ? 'Ahoy' : 'Bonsoir'));

// Cartes du pont « en ligne » (en plus du poker)
$online = [
    ['page' => 'echecs-online', 'name' => 'Échecs en ligne', 'desc' => 'Duel classé ELO contre un vrai joueur.', 'art' => 'token-tower', 'tag' => 'ELO'],
    ['page' => 'puissance4-online', 'name' => 'Puissance 4 en ligne', 'desc' => 'Partie publique ou code privé pour un ami.', 'art' => 'token-anchor', 'tag' => 'ELO'],
];
?>
<section class="hero">
    <div class="sea-edge">
        <div class="sea">
            <div class="hero-inner">
                <div>
                    <p class="eyebrow" style="color:var(--gold-light)">Le port · <?= e(date('d/m/Y')) ?></p>
                    <h1><?= $greeting ?>, <?= e($user['username']) ?> !</h1>
                    <p class="hand">quel trésor vas-tu déterrer aujourd'hui ?</p>
                    <div class="stat-chips mt-1" style="max-width:520px">
                        <div class="stat-chip"><strong><?= $totalPlayed ?></strong><span>parties</span></div>
                        <div class="stat-chip"><strong><?= $totalWon ?></strong><span>victoires</span></div>
                        <div class="stat-chip"><strong><?= $seals ?></strong><span>sceaux</span></div>
                        <div class="stat-chip"><strong><?= $streak ?>🔥</strong><span>série du jour</span></div>
                    </div>
                </div>
                <div class="hero-art"><?= art('chest-closed', 'Coffre au trésor') ?></div>
            </div>
        </div>
    </div>
</section>

<div class="container">
    <div class="home-grid">
        <div>
            <?php foreach (gameCategories() as $catKey => $category): ?>
                <div class="category-head">
                    <h2 class="title-underline"><?= e($category['label']) ?></h2>
                    <span class="hand"><?= e($category['hand']) ?></span>
                </div>
                <div class="games-list">
                    <?php foreach ($byCategory[$catKey] ?? [] as $slug => $game): ?>
                        <?php $s = $stats[$slug] ?? null; ?>
                        <a href="/?page=<?= e($game['page']) ?>" class="game-card <?= $catKey === 'online' ? 'game-card-online' : '' ?>">
                            <?php if (!empty($game['daily'])): ?><span class="tag badge badge-gold">Défi du jour</span><?php endif; ?>
                            <div class="game-card-art"><?= art($game['art'], '') ?></div>
                            <div class="game-card-body">
                                <h3><?= e($game['name']) ?></h3>
                                <p><?= e($game['desc']) ?></p>
                                <div class="game-card-foot">
                                    <?php if ($s && $s['played'] > 0): ?>
                                        <span><?= $s['played'] ?> partie<?= $s['played'] > 1 ? 's' : '' ?></span>
                                        <span class="record"><?= $game['ranking'] === 'won'
                                            ? $s['won'] . ' victoire' . ($s['won'] > 1 ? 's' : '')
                                            : 'record ' . number_format($s['best_score'], 0, ',', ' ') ?></span>
                                    <?php else: ?>
                                        <span class="muted">Jamais joué</span><span class="record">À l'abordage →</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>

                    <?php if ($catKey === 'online'): ?>
                        <?php foreach ($online as $o): ?>
                            <?php $r = ratingGet($userId, $o['art'] === 'token-tower' ? 'echecs' : 'puissance4'); ?>
                            <a href="/?page=<?= $o['page'] ?>" class="game-card game-card-online">
                                <span class="tag badge badge-sea"><?= $o['tag'] ?> <?= $r['rating'] ?></span>
                                <div class="game-card-art"><?= art($o['art'], '') ?></div>
                                <div class="game-card-body">
                                    <h3><?= e($o['name']) ?></h3>
                                    <p><?= e($o['desc']) ?></p>
                                    <div class="game-card-foot">
                                        <span><?= $r['games'] ?> duel<?= $r['games'] > 1 ? 's' : '' ?></span>
                                        <span class="record"><?= e(ratingRank($r['rating'])['label']) ?></span>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                        <a href="/?page=chat" class="game-card game-card-online">
                            <div class="game-card-art"><?= art('bottle', '') ?></div>
                            <div class="game-card-body">
                                <h3>La Taverne</h3>
                                <p>Le salon où l'on se vante de ses exploits.</p>
                                <div class="game-card-foot"><span class="muted">Chat en direct</span><span class="record">Trinquer →</span></div>
                            </div>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <aside class="home-side">
            <a href="/?page=daily" class="daily-card">
                <p class="eyebrow">Défi n°<?= dailyNumber() ?> · <?= count($dailyDone) ?>/3</p>
                <h3>Le défi du jour t'attend</h3>
                <p style="font-size:.85rem">La même grille pour tout le monde. Un seul essai.</p>
                <div class="daily-games">
                    <?php foreach (dailyGames() as $g => $d): ?>
                        <span class="daily-game <?= isset($dailyDone[$g]) ? 'done' : '' ?>"><?= isset($dailyDone[$g]) ? icon('check') : '' ?><?= e($games[$g]['name']) ?></span>
                    <?php endforeach; ?>
                </div>
            </a>

            <div class="card" style="margin:0">
                <div class="card-head"><h3>Équipage</h3><a href="/?page=crew" class="pill">Gérer</a></div>
                <?php if ($friendsOnline): ?>
                    <div class="stack">
                        <?php foreach (array_slice($friendsOnline, 0, 5) as $f): ?>
                            <div class="feed-item"><?= avatar($f['username']) ?><div><b><?= e($f['username']) ?></b><time><span class="online-dot on"></span> au port</time></div></div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="hand">personne à quai pour l'instant…</p>
                    <a href="/?page=crew" class="btn btn-sm btn-sea mt-1"><?= icon('plus') ?>Recruter des matelots</a>
                <?php endif; ?>
            </div>

            <div class="card" style="margin:0">
                <h3 class="mb-1">Échos du port</h3>
                <?php if ($feed): ?>
                    <div class="feed">
                        <?php foreach ($feed as $item): ?>
                            <div class="feed-item">
                                <?= avatar($item['user']) ?>
                                <div><b><?= e($item['user']) ?></b> <?= $item['html'] ?><time><?= timeAgo($item['at']) ?></time></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="hand">la mer est calme… sois le premier à faire des vagues !</p>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</div>
