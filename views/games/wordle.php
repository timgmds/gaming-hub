<?php
$stats = getUserStats(getUserId());
$wordleStats = $stats['wordle'] ?? ['played' => 0, 'won' => 0, 'win_rate' => 0];
?>
<div class="container container-narrow">
    <?php view('partials/game-head', [
        'slug' => 'wordle', 'title' => 'Wordle', 'art' => 'quill', 'daily' => $daily,
        'hand' => 'cinq lettres, six essais, une plume',
        'actions' => $daily ? '' : '<button class="btn btn-primary" onclick="newGame()">' . icon('refresh') . 'Nouveau mot</button>',
    ]) ?>

    <div class="game-stage">
        <div class="stat-chips" style="width:min(380px,100%)">
            <div class="stat-chip"><strong><?= (int) $wordleStats['played'] ?></strong><span>jouées</span></div>
            <div class="stat-chip"><strong><?= (int) $wordleStats['won'] ?></strong><span>gagnées</span></div>
            <div class="stat-chip"><strong><?= e($wordleStats['win_rate']) ?>%</strong><span>réussite</span></div>
        </div>

        <div class="message" id="message" role="status"></div>
        <div class="grid" id="grid"></div>
        <div class="keyboard" id="keyboard"></div>
    </div>
</div>

<div class="modal-backdrop game-over-overlay" id="gameOverOverlay">
    <div class="modal" id="gameOverContent">
        <div class="modal-art"><img id="gameOverArt" src="<?= asset('assets/img/art/chest-open.webp') ?>" alt=""></div>
        <h2 id="gameOverTitle">Mot trouvé !</h2>
        <p class="eyebrow">Le mot était</p>
        <div class="word" id="correctWord">XXXXX</div>
        <p class="hand" id="attemptsInfo"></p>
        <div class="modal-actions">
            <?php if ($daily): ?>
                <a class="btn btn-primary" href="/?page=daily">Classement du jour</a>
            <?php else: ?>
                <button class="btn btn-primary" onclick="newGame()"><?= icon('refresh') ?>Rejouer</button>
            <?php endif; ?>
            <a class="btn" href="/?page=home">Retour au port</a>
        </div>
    </div>
</div>

<style>
.game-over-overlay { display: none; }
.game-over-overlay.show { display: flex; }
.grid { display: flex; flex-direction: column; gap: 7px; }
.grid .row { display: flex; gap: 7px; }
.tile {
    --t: min(58px, calc((100vw - 80px) / 5));
    width: var(--t); height: var(--t);
    display: flex; align-items: center; justify-content: center;
    font-family: var(--font-title); font-weight: 900; font-size: calc(var(--t) * .55);
    text-transform: uppercase; color: var(--ink);
    background: var(--paper-4); border: 2px solid rgba(43, 29, 20, .3); border-radius: 10px;
}
.tile.filled { border-color: var(--ink); box-shadow: 0 3px 0 var(--ink); animation: tileIn .12s; }
.tile.flip { animation: flipIn .45s ease; }
.tile.correct { background: var(--green); color: #fff; border-color: var(--ink); box-shadow: 0 3px 0 var(--ink); }
.tile.present { background: var(--gold); color: var(--ink); border-color: var(--ink); box-shadow: 0 3px 0 var(--ink); }
.tile.absent  { background: #8e7d6b; color: #f3e6d0; border-color: var(--ink); box-shadow: 0 3px 0 var(--ink); }
@keyframes tileIn { 50% { transform: scale(1.1); } }
@keyframes flipIn { 0% { transform: rotateX(90deg); } 100% { transform: none; } }

.keyboard { display: flex; flex-direction: column; gap: 6px; width: min(520px, 100%); }
.keyboard-row { display: flex; gap: 5px; justify-content: center; }
.key {
    flex: 1; max-width: 46px; height: 52px; padding: 0;
    font-weight: 900; font-size: .95rem; color: var(--ink);
    background: var(--paper-3); border: 2px solid var(--ink); border-radius: 8px;
    box-shadow: 0 3px 0 var(--ink); cursor: pointer; touch-action: manipulation;
    transition: transform .08s;
}
.key:active { transform: translateY(3px); box-shadow: 0 0 0 var(--ink); }
.key.wide { max-width: 78px; flex: 1.6; font-size: .72rem; }
.key.correct { background: var(--green); color: #fff; }
.key.present { background: var(--gold); }
.key.absent { background: #8e7d6b; color: #e8d9c0; }

.message {
    min-height: 2.2rem; font-family: var(--font-hand); font-size: 1.35rem; color: var(--red);
    opacity: 0; transition: opacity .2s;
}
.message.show { opacity: 1; }
.message.success { color: var(--green); }
.word { font-family: var(--font-logo); font-size: 2.4rem; letter-spacing: .18em; color: var(--sea-ink); margin: .2rem 0 .4rem; }
</style>

<script src="<?= asset('assets/js/games/wordle.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (!window.wordleGame) {
        window.wordleGame = new Wordle();
    }
});
</script>
