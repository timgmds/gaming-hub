<link rel="stylesheet" href="https://unpkg.com/@chrisoakman/chessboardjs@1.0.0/dist/chessboard-1.0.0.min.css">
<!-- chessboard.js a besoin de jQuery -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/chess.js/0.10.3/chess.min.js"></script>
<script src="https://unpkg.com/@chrisoakman/chessboardjs@1.0.0/dist/chessboard-1.0.0.min.js"></script>

<div class="container container-narrow">
    <?php view('partials/game-head', [
        'slug' => 'echecs', 'title' => 'Échecs', 'art' => 'token-tower',
        'hand' => "affronte l'IA du capitaine, ou un vrai joueur",
        'actions' => '<select id="chess-diff" class="form-select" title="Niveau de l\'IA"><option value="1">Mousse</option><option value="2" selected>Matelot</option><option value="3">Capitaine</option></select>'
            . '<button onclick="chessGame.reset()" class="btn btn-primary">' . icon('refresh') . 'Nouvelle partie</button>',
    ]) ?>

    <div class="online-strip card card-sea">
        <strong>En ligne, classé ELO :</strong>
        <button class="btn btn-sm btn-sea" data-online="find_public">Trouver un adversaire</button>
        <button class="btn btn-sm" data-online="create_private">Salle privée</button>
        <form class="join-row" id="chess-join"><input class="form-input" name="code" maxlength="5" placeholder="Code" required><button class="btn btn-sm btn-gold">Rejoindre</button></form>
    </div>

    <p id="status" class="game-status" style="margin:0 auto 1rem;width:fit-content">Blancs à jouer</p>
    <div class="board-frame wood chess-frame"><div id="board"></div></div>
    <p class="hand text-center mt-1">tu joues les blancs · glisse-dépose les pièces</p>
</div>

<script src="<?= asset('assets/js/games/echecs.js') ?>"></script>
<script>
document.querySelectorAll('[data-online]').forEach(btn => btn.addEventListener('click', async () => {
    btn.disabled = true;
    const res = await GH.post('/api/echecs.php?action=' + btn.dataset.online);
    if (res.success) location.href = '/?page=echecs-online&id=' + res.room_id;
    else { GH.toast(res.error, { art: 'bottle' }); btn.disabled = false; }
}));
document.getElementById('chess-join').addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await GH.post('/api/echecs.php?action=join_private', { code: e.target.code.value.trim() });
    if (res.success) location.href = '/?page=echecs-online&id=' + res.room_id;
    else GH.toast(res.error, { art: 'bottle' });
});
</script>
