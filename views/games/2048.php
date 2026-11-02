<?php
$stats = getUserStats(getUserId());
$bestScore = $stats['2048']['best_score'] ?? 0;
?>
<div class="container">
    <?php view('partials/game-head', [
        'slug' => '2048', 'title' => '2048', 'art' => 'chest-closed',
        'hand' => 'fusionne les pièces jusqu\'au trésor ultime',
        'actions' => '<button onclick="newGame()" class="btn btn-primary">' . icon('refresh') . 'Nouvelle partie</button>',
    ]) ?>

    <div class="game-stage">
        <div class="stat-chips" style="width:min(420px,100%)">
            <div class="stat-chip"><strong id="score">0</strong><span>score</span></div>
            <div class="stat-chip"><strong id="bestScore" data-best="<?= (int) $bestScore ?>"><?= (int) $bestScore ?></strong><span>record</span></div>
            <div class="stat-chip"><strong id="gameTime">0:00</strong><span>temps</span></div>
        </div>

        <div class="board-frame wood"><div id="grid"></div></div>
        <p class="hand">flèches du clavier ou glisse ton doigt sur la grille</p>
    </div>

    <div id="gameOverOverlay" class="modal-backdrop" style="display:none">
        <div class="modal">
            <div class="modal-art"><?= art('chest-open', '') ?></div>
            <h2>Plus de place !</h2>
            <p class="eyebrow">Score final</p>
            <p id="finalScore" style="font-family:var(--font-title);font-weight:900;font-size:3rem;color:var(--red);line-height:1">0</p>
            <div class="modal-actions"><button onclick="newGame()" class="btn btn-primary btn-large"><?= icon('refresh') ?>Rejouer</button></div>
        </div>
    </div>
</div>

<style>
#grid {
    --size: min(84px, calc((100vw - 90px) / 4));
    display: grid;
    grid-template-columns: repeat(4, var(--size));
    grid-template-rows: repeat(4, var(--size));
    gap: 10px;
    touch-action: none;
}
.cell {
    width: var(--size); height: var(--size);
    background: rgba(245, 229, 201, .18);
    border: 2px dashed rgba(245, 229, 201, .35);
    border-radius: 12px;
    display: flex; justify-content: center; align-items: center;
    font-family: var(--font-title); font-weight: 900; font-size: calc(var(--size) * .4);
    color: var(--ink);
    transition: transform .1s ease-in-out;
}
.cell[class*="tile-"]:not(.tile-0) { border: 2px solid var(--ink); box-shadow: 0 4px 0 var(--ink); }
.tile-new { animation: tilePop .22s var(--ease); }
@keyframes tilePop { 0% { transform: scale(0); } 60% { transform: scale(1.15); } 100% { transform: scale(1); } }
/* De la pièce de cuivre au lingot d'or */
.tile-2    { background: var(--paper-4); }
.tile-4    { background: var(--paper-2); }
.tile-8    { background: #e9b97a; }
.tile-16   { background: #df8f4f; color: #fff7ea; }
.tile-32   { background: #c9603b; color: #fff7ea; }
.tile-64   { background: var(--red); color: #fff7ea; }
.tile-128  { background: var(--gold-light); font-size: calc(var(--size) * .34); }
.tile-256  { background: var(--gold); font-size: calc(var(--size) * .34); }
.tile-512  { background: #c99528; color: #fff7ea; font-size: calc(var(--size) * .34); }
.tile-1024 { background: var(--sea); color: var(--gold-light); font-size: calc(var(--size) * .28); }
.tile-2048 { background: radial-gradient(circle at 35% 30%, #fff1b0, var(--gold) 55%, var(--gold-dark)); font-size: calc(var(--size) * .28); box-shadow: 0 4px 0 var(--ink), 0 0 18px var(--gold-light) !important; }
.tile-4096 { background: var(--ink); color: var(--gold-light); font-size: calc(var(--size) * .26); }
#gameOverOverlay.show { display: flex !important; }
</style>

<script src="<?= asset('assets/js/games/2048.js') ?>"></script>
