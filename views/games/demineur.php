<div class="container">
    <?php view('partials/game-head', [
        'slug' => 'demineur', 'title' => 'Démineur', 'art' => 'lantern', 'daily' => $daily,
        'hand' => 'fouille la cale sans réveiller la poudre',
    ]) ?>

    <?php if (!$daily): ?>
        <div class="pills difficulty-bar" style="justify-content:center;margin-bottom:1.2rem">
            <button onclick="changeDifficulty('easy')" class="pill btn-diff">Mousse <small class="muted">9×9 · 10</small></button>
            <button onclick="changeDifficulty('medium')" class="pill btn-diff">Matelot <small class="muted">16×16 · 40</small></button>
            <button onclick="changeDifficulty('hard')" class="pill btn-diff">Capitaine <small class="muted">30×16 · 99</small></button>
            <button onclick="customGame()" class="pill btn-diff"><?= icon('gear') ?>Perso</button>
        </div>
    <?php endif; ?>

    <div class="game-stage">
        <div class="stat-chips" style="width:min(320px,100%)">
            <div class="stat-chip"><strong id="mine-info">10</strong><span>barils</span></div>
            <div class="stat-chip"><strong id="timer-info">0:00</strong><span>temps</span></div>
        </div>
        <div id="game-wrapper" style="overflow-x:auto;max-width:100%;padding-bottom:.5rem">
            <div id="game-container" class="board-frame wood" style="display:inline-block"></div>
        </div>
        <p class="hand">clic gauche : fouiller · clic droit : drapeau (boutons sous la grille sur mobile)</p>
    </div>
</div>

<script src="<?= asset('assets/js/games/demineur.js') ?>"></script>
