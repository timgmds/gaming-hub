<div class="container">
    <?php view('partials/game-head', [
        'slug' => 'sudoku', 'title' => 'Sudoku', 'art' => 'token-book', 'daily' => $daily,
        'hand' => 'chiffres et logique, sans boussole',
    ]) ?>

    <?php if (!$daily): ?>
        <div class="pills" style="justify-content:center;margin-bottom:1.2rem">
            <button onclick="startGame('easy')" class="pill" data-diff="easy">Mousse</button>
            <button onclick="startGame('medium')" class="pill" data-diff="medium">Matelot</button>
            <button onclick="startGame('hard')" class="pill" data-diff="hard">Capitaine</button>
        </div>
    <?php endif; ?>

    <div class="game-stage">
        <div class="stat-chips" style="width:min(320px,100%)">
            <div class="stat-chip"><strong id="timer-info">0:00</strong><span>temps</span></div>
        </div>
        <div id="message-area" class="hand" style="min-height:1.6em;color:var(--red)"></div>

        <div id="sudoku-wrapper" class="board-frame wood">
            <div id="sudoku-grid"></div>
        </div>

        <div class="numpad">
            <?php for ($n = 1; $n <= 9; $n++): ?>
                <button class="btn num-btn" onclick="fillNumber(<?= $n ?>)"><?= $n ?></button>
            <?php endfor; ?>
            <button class="btn btn-primary num-btn" onclick="fillNumber(0)" aria-label="Effacer"><?= icon('x') ?></button>
        </div>
    </div>
</div>

<style>
#sudoku-grid {
    display: grid;
    grid-template-columns: repeat(9, 1fr);
    width: min(450px, calc(100vw - 70px));
    aspect-ratio: 1;
    background: var(--paper-4);
    border: 2.5px solid var(--ink);
    border-radius: 6px;
    overflow: hidden;
}
#sudoku-grid .cell {
    border: 1px solid rgba(43, 29, 20, .2);
    display: flex; align-items: center; justify-content: center;
    font-family: var(--font-title); font-weight: 800; font-size: clamp(1rem, 4vw, 1.5rem);
    cursor: pointer; user-select: none; color: var(--ink);
    transition: background .12s;
}
#sudoku-grid .cell:nth-child(3n):not(:nth-child(9n)) { border-right: 2.5px solid var(--ink); }
#sudoku-grid .cell:nth-child(n+19):nth-child(-n+27),
#sudoku-grid .cell:nth-child(n+46):nth-child(-n+54) { border-bottom: 2.5px solid var(--ink); }
#sudoku-grid .cell.fixed { background: var(--paper-2); }
#sudoku-grid .cell.user-input { color: var(--sea-ink); font-family: var(--font-hand); font-size: clamp(1.3rem, 5vw, 2rem); }
#sudoku-grid .cell.highlight { background: #f3e2bf; }
#sudoku-grid .cell.same-number { background: var(--sea-light); }
#sudoku-grid .cell.selected { background: var(--gold-light) !important; }
#sudoku-grid .cell.error { color: var(--red); background: #f6d0c3 !important; }
.numpad { display: grid; grid-template-columns: repeat(5, 1fr); gap: .5rem; width: min(450px, 100%); }
.num-btn { padding: .7rem 0; font-family: var(--font-title); font-size: 1.3rem; }
.pill[data-diff].active { background: var(--gold); box-shadow: var(--shadow-sm); }
</style>

<script src="<?= asset('assets/js/games/sudoku.js') ?>"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        window.sudokuGame = new SudokuGame();
    });
    function startGame(diff) { window.sudokuGame.startNewGame(diff); }
    function fillNumber(num) { window.sudokuGame.fillCell(num); }
</script>
