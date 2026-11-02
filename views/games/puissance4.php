<div class="container">
    <?php view('partials/game-head', [
        'slug' => 'puissance4', 'title' => 'Puissance 4', 'art' => 'token-anchor',
        'hand' => 'quatre jetons alignés et le trésor est à toi',
        'actions' => '<span id="difficulty-selector" hidden><select id="p4-difficulty" class="form-select" title="Niveau de l\'IA">'
            . '<option value="easy">Mousse</option><option value="medium" selected>Matelot</option><option value="hard">Capitaine</option></select></span>',
    ]) ?>

    <div id="mode-selection">
        <div class="category-head"><h2 class="title-underline">Au port</h2><span class="hand">sur cet écran</span></div>
        <div class="mode-grid">
            <button onclick="showDifficultyAndStart()" class="mode-card">
                <?= art('token-anchor', '') ?><strong>Contre l'IA</strong><span>Trois niveaux, du mousse au capitaine.</span>
            </button>
            <button onclick="startGame('pvp')" class="mode-card">
                <?= art('compass', '') ?><strong>À deux</strong><span>Chacun son tour sur le même écran.</span>
            </button>
        </div>

        <div class="category-head"><h2 class="title-underline">Au large</h2><span class="hand">contre de vrais joueurs, classé ELO</span></div>
        <div class="mode-grid">
            <button onclick="playOnline('public', this)" class="mode-card online">
                <?= art('ship', '') ?><strong>Trouver un adversaire</strong><span>Partie publique, premier arrivé.</span>
            </button>
            <button onclick="playOnline('private', this)" class="mode-card online">
                <?= art('key', '') ?><strong>Salle privée</strong><span>Un code à partager ou des amis à inviter.</span>
            </button>
            <form class="mode-card online" onsubmit="joinPrivate(event)">
                <?= art('wax-seal', '') ?><strong>Rejoindre avec un code</strong>
                <span class="join-row"><input class="form-input" name="code" maxlength="5" placeholder="ABCDE" required autocomplete="off"><button class="btn btn-sm btn-gold">Go</button></span>
            </form>
        </div>
    </div>

    <div id="game-area" style="display:none">
        <div class="duel-bar">
            <div id="status-display" class="status-display player1">Tour des rouges</div>
            <button onclick="resetGame()" class="btn btn-sm"><?= icon('refresh') ?>Recommencer</button>
            <button onclick="location.reload()" class="btn btn-sm">Changer de mode</button>
        </div>
        <div class="board-frame sea p4-frame">
            <div id="p4-board" class="p4-board"></div>
        </div>
    </div>
</div>

<script src="<?= asset('assets/js/games/puissance4.js') ?>"></script>
<script>
    function showDifficultyAndStart() {
        document.getElementById('difficulty-selector').hidden = false;
        startGame('pvc');
    }

    function startGame(mode) {
        document.getElementById('mode-selection').style.display = 'none';
        document.getElementById('game-area').style.display = 'block';
        if (!window.p4Game) window.p4Game = new Puissance4();
        window.p4Game.start(mode);
    }

    function resetGame() {
        window.p4Game.reset();
    }

    const P4_API = '/api/puissance4.php';

    async function playOnline(type, btn) {
        btn.disabled = true;
        btn.querySelector('strong').textContent = 'On hisse les voiles…';
        try {
            const data = await GH.post(`${P4_API}?action=${type === 'public' ? 'find_public' : 'create_private'}`);
            if (data.success) {
                location.href = '/?page=puissance4-online&id=' + data.room_id;
                return;
            }
            GH.toast(data.error, { art: 'bottle' });
        } catch (e) {
            GH.toast('Erreur de connexion', { art: 'bottle' });
        }
        btn.disabled = false;
    }

    async function joinPrivate(e) {
        e.preventDefault();
        const code = e.target.code.value.trim();
        const data = await GH.post(`${P4_API}?action=join_private`, { code });
        if (data.success) location.href = '/?page=puissance4-online&id=' + data.room_id;
        else GH.toast(data.error, { art: 'bottle' });
    }
</script>
