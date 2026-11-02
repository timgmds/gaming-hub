<div class="container">
    <?php view('partials/game-head', [
        'slug' => 'bataille', 'title' => 'Bataille navale', 'art' => 'ship',
        'hand' => 'coule leur flotte avant qu\'ils ne coulent la tienne',
        'actions' => '<button onclick="bnGame.init()" class="btn btn-primary">' . icon('refresh') . 'Rejouer</button>',
    ]) ?>

    <div id="bn-msg" class="game-status" style="margin:0 auto 1.4rem;width:fit-content">Place tes navires…</div>

    <div class="battleship-wrapper">
        <div class="card grid-container">
            <h3>Flotte ennemie</h3>
            <p class="hand">clique pour tirer un boulet</p>
            <div id="cpu-grid" class="bn-grid"></div>
        </div>
        <div class="card grid-container">
            <h3>Ma flotte</h3>
            <p class="hand">garde un œil sur tes navires</p>
            <div id="player-grid" class="bn-grid"></div>
            <div class="controls">
                <button onclick="bnGame.randomizeShips()" class="btn btn-sm btn-sea"><?= icon('refresh') ?>Placement aléatoire</button>
            </div>
        </div>
    </div>
</div>

<style>
.battleship-wrapper { display: flex; justify-content: center; gap: 1.5rem; flex-wrap: wrap; }
.grid-container { text-align: center; margin: 0; }
.grid-container h3 { font-size: 1.3rem; color: var(--red); }
.grid-container .hand { margin-bottom: .6rem; }
.controls { margin-top: .9rem; }
.bn-grid {
    --cell: min(32px, calc((100vw - 90px) / 10));
    display: grid; grid-template-columns: repeat(10, var(--cell)); gap: 2px;
    padding: 6px; border: var(--line); border-radius: 10px;
    background: var(--sea) var(--tex-sea); background-size: 300px;
    margin: 0 auto; width: fit-content;
}
.bn-cell {
    width: var(--cell); height: var(--cell); cursor: crosshair;
    background: rgba(207, 227, 225, .22); border-radius: 4px;
    transition: transform .1s, background .2s;
}
#cpu-grid .bn-cell:hover { background: rgba(240, 205, 111, .55); transform: scale(1.08); }
.bn-cell.miss { background: rgba(251, 242, 225, .85); position: relative; }
.bn-cell.miss::after { content: ''; position: absolute; inset: 35%; border-radius: 50%; background: var(--sea); }
.bn-cell.hit { background: var(--red); box-shadow: inset 0 0 0 2px var(--ink); animation: hitFlash .4s; }
.bn-cell.ship { background: #8b5a3c; box-shadow: inset 0 0 0 1.5px var(--ink); }
.bn-cell.sunk { background: var(--ink); box-shadow: inset 0 0 0 2px var(--red); }
@keyframes hitFlash { 0% { transform: scale(1.4); background: var(--gold-light); } }
</style>
<script src="<?= asset('assets/js/games/bataille.js') ?>"></script>
