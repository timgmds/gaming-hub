<?php
$roomId = (int) ($_GET['id'] ?? 0);
$code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['code'] ?? '')));
if ($roomId <= 0 && $code === '') {
    redirect('/?page=echecs');
}
?>
<link rel="stylesheet" href="https://unpkg.com/@chrisoakman/chessboardjs@1.0.0/dist/chessboard-1.0.0.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/chess.js/0.10.3/chess.min.js"></script>
<script src="https://unpkg.com/@chrisoakman/chessboardjs@1.0.0/dist/chessboard-1.0.0.min.js"></script>

<div class="container container-narrow">
    <?php view('partials/game-head', [
        'slug' => 'echecs', 'title' => 'Échecs en ligne', 'art' => 'token-tower',
        'hand' => 'duel classé ELO, coups vérifiés par le serveur',
        'back' => '/?page=echecs',
        'actions' => '<button class="btn" id="draw-btn" hidden>Proposer nulle</button><button class="btn" data-duel-leave>' . icon('flag') . 'Abandonner</button>',
    ]) ?>

    <?php view('partials/duel-shell', ['waitingArt' => 'token-tower']) ?>

    <div id="draw-offer" class="alert alert-info" hidden>
        <span>Ton adversaire propose la nulle.</span>
        <button class="btn btn-sm btn-success" data-draw="accept" style="margin-left:auto">Accepter</button>
        <button class="btn btn-sm" data-draw="decline">Refuser</button>
    </div>

    <div class="board-frame wood chess-frame"><div id="board"></div></div>
    <p class="hand text-center mt-1" id="moves-count"></p>
</div>

<script src="<?= asset('assets/js/duel.js') ?>"></script>
<script>
(function () {
    const game = new Chess();
    let board = null;
    let myColor = null;
    let lastFen = null;

    const duel = GH.duel({
        api: '/api/echecs.php',
        game: 'echecs',
        menu: '/?page=echecs',
        roomId: <?= $roomId ?>,
        code: <?= json_encode($code) ?>,
        render(data) {
            if (data.my_color && !board) {
                myColor = data.my_color;
                board = Chessboard('board', {
                    draggable: true,
                    position: data.fen,
                    orientation: myColor === 'w' ? 'white' : 'black',
                    pieceTheme: 'https://chessboardjs.com/img/chesspieces/wikipedia/{piece}.png',
                    onDragStart: (src, piece) => {
                        const d = duel.data;
                        if (!d || d.status !== 'playing' || !d.my_turn) return false;
                        if (piece[0] !== myColor) return false;
                    },
                    onDrop: (from, to) => {
                        const move = game.move({ from, to, promotion: 'q' });
                        if (!move) return 'snapback';
                        GH.sound('move');
                        duel.act('move', { uci: from + to + (move.promotion || '') }).then(res => {
                            if (!res.success) { game.load(lastFen); board.position(lastFen); }
                        });
                    },
                    onSnapEnd: () => board.position(game.fen()),
                });
                window.addEventListener('resize', () => board.resize());
            }
            if (board && data.fen !== lastFen) {
                if (lastFen && data.my_turn) GH.sound(data.in_check ? 'coin' : 'move');
                lastFen = data.fen;
                game.load(data.fen);
                board.position(data.fen);
            }
            document.querySelectorAll('.square-55d63').forEach(s => s.classList.remove('last-move'));
            (data.last || []).forEach(sq => document.querySelector(`.square-${sq}`)?.classList.add('last-move'));
            document.getElementById('moves-count').textContent = data.moves.length
                ? `${Math.ceil(data.moves.length / 2)} coup${data.moves.length > 2 ? 's' : ''} joué${data.moves.length > 2 ? 's' : ''}${data.in_check ? ' · échec !' : ''}`
                : (myColor ? `tu joues les ${myColor === 'w' ? 'blancs, à toi d\'ouvrir' : 'noirs'}` : '');
            document.getElementById('draw-btn').hidden = data.status !== 'playing' || data.draw_offer === 'mine';
            document.getElementById('draw-offer').hidden = data.draw_offer !== 'theirs' || data.status !== 'playing';
        },
    });

    document.getElementById('draw-btn').addEventListener('click', async () => {
        const res = await duel.act('draw', { op: 'offer' });
        if (res.success) GH.toast('Proposition de nulle envoyée.', { art: 'bottle' });
    });
    document.querySelectorAll('[data-draw]').forEach(b => b.addEventListener('click', () => duel.act('draw', { op: b.dataset.draw })));
})();
</script>
