<?php
$roomId = (int) ($_GET['id'] ?? 0);
$code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['code'] ?? '')));
if ($roomId <= 0 && $code === '') {
    redirect('/?page=puissance4');
}
?>
<div class="container container-narrow">
    <?php view('partials/game-head', [
        'slug' => 'puissance4', 'title' => 'Puissance 4 en ligne', 'art' => 'token-anchor',
        'hand' => 'duel classé ELO, que le meilleur aligne',
        'back' => '/?page=puissance4',
        'actions' => '<button class="btn" data-duel-leave>' . icon('flag') . 'Quitter</button>',
    ]) ?>

    <?php view('partials/duel-shell', ['waitingArt' => 'token-anchor']) ?>

    <div class="board-frame sea p4-frame">
        <div id="p4-board" class="p4-board disabled"></div>
    </div>
</div>

<script src="<?= asset('assets/js/duel.js') ?>"></script>
<script>
(function () {
    const board = document.getElementById('p4-board');
    let previous = null;

    for (let r = 0; r < 6; r++) {
        for (let c = 0; c < 7; c++) {
            const cell = document.createElement('div');
            cell.className = 'p4-cell';
            cell.id = `cell-${r}-${c}`;
            cell.addEventListener('click', () => play(c));
            board.appendChild(cell);
        }
    }

    const duel = GH.duel({
        api: '/api/puissance4.php',
        game: 'puissance4',
        menu: '/?page=puissance4',
        roomId: <?= $roomId ?>,
        code: <?= json_encode($code) ?>,
        render(data) {
            const grid = data.board;
            const win = new Set((data.win_line || []).map(([r, c]) => `${r}-${c}`));
            let dropped = false;
            for (let r = 0; r < 6; r++) {
                for (let c = 0; c < 7; c++) {
                    const val = grid[r][c];
                    let cls = 'p4-cell' + (val === 1 ? ' red' : val === 2 ? ' yellow' : '');
                    if (previous && val !== 0 && previous[r][c] === 0) { cls += ' new-piece'; dropped = true; }
                    if (win.has(`${r}-${c}`)) cls += ' win';
                    document.getElementById(`cell-${r}-${c}`).className = cls;
                }
            }
            if (dropped) GH.sound('drop');
            previous = grid.map(row => row.slice());
            board.classList.toggle('disabled', !data.my_turn);
            board.dataset.color = data.my_color;
        },
    });

    async function play(col) {
        if (board.classList.contains('disabled')) return;
        board.classList.add('disabled');
        await duel.act('play', { col });
    }
})();
</script>
