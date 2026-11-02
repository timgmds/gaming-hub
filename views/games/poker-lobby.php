<div class="container container-narrow">
    <?php view('partials/game-head', [
        'slug' => 'poker', 'title' => "Poker Texas Hold'em", 'art' => 'token-crown',
        'hand' => 'le tripot du Pavillon noir, bluff et doublons',
        'actions' => '<button onclick="toggleCreate()" class="btn btn-primary">' . icon('plus') . 'Ouvrir une table</button>',
    ]) ?>

    <form id="create-form" class="card card-gold" hidden onsubmit="createTable(event)">
        <h3 class="mb-1">Nouvelle table</h3>
        <div class="poker-create-grid">
            <div class="form-group">
                <label for="t-name">Nom de la table</label>
                <input id="t-name" type="text" maxlength="40" placeholder="Table de <?= e(getUsername()) ?>">
            </div>
            <div class="form-group">
                <label for="t-chips">Tapis de départ</label>
                <input id="t-chips" type="number" min="100" max="100000" step="100" value="1000" required>
            </div>
            <div class="form-group">
                <label for="t-bb">Grosse blinde</label>
                <input id="t-bb" type="number" min="2" max="10000" step="2" value="20" required>
            </div>
        </div>
        <p class="hand mb-1">tu pourras recruter des bots une fois assis · la petite blinde vaut la moitié de la grosse</p>
        <button type="submit" class="btn btn-success"><?= icon('check') ?>Ouvrir et s'asseoir</button>
        <span id="create-error" class="field-hint" style="color:var(--red);margin-left:1rem"></span>
    </form>

    <div class="category-head"><h2 class="title-underline">Tables ouvertes</h2><span class="hand">rafraîchi toutes les 5 secondes</span></div>
    <div id="lobby-tables" class="stack"><div class="card text-center muted">On compte les tables…</div></div>
</div>

<style>
.poker-create-grid { display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 1rem; }
.poker-row .seal { font-size: 1rem; }
.poker-row .meta { color: var(--ink-soft); font-size: .88rem; }
.poker-seats { display: flex; gap: 3px; margin-top: .3rem; }
.poker-seats i { width: 12px; height: 12px; border-radius: 50%; border: 1.5px solid var(--ink); background: var(--paper-4); }
.poker-seats i.on { background: var(--red); }
.poker-seats i.bot { background: var(--ink); }
@media (max-width: 700px) { .poker-create-grid { grid-template-columns: 1fr; } }
</style>

<script>
(function () {
    const API = '/api/poker.php';

    window.toggleCreate = function () {
        const form = document.getElementById('create-form');
        form.hidden = !form.hidden;
        if (!form.hidden) document.getElementById('t-name').focus();
    };

    window.createTable = async function (e) {
        e.preventDefault();
        const errorEl = document.getElementById('create-error');
        errorEl.textContent = '';
        const data = await GH.post(`${API}?action=create`, {
            name: document.getElementById('t-name').value,
            chips: parseInt(document.getElementById('t-chips').value, 10),
            big_blind: parseInt(document.getElementById('t-bb').value, 10),
        });
        if (data.success) window.location.href = '/?page=poker-room&id=' + data.table_id;
        else errorEl.textContent = data.error;
    };

    async function loadLobby() {
        let data;
        try {
            data = await GH.get(API, { action: 'list' });
        } catch (e) {
            return console.error('Lobby :', e);
        }
        const div = document.getElementById('lobby-tables');
        if (!data.success) return;
        if (!data.tables.length) {
            div.innerHTML = `<div class="empty-state card"><img src="${GH.asset('chest-closed')}" alt="" style="width:110px">
                <h3>Aucune table ouverte</h3><p class="hand">ouvre la tienne et appelle l'équipage !</p></div>`;
            return;
        }
        div.innerHTML = data.tables.map(t => {
            const full = t.players_count >= t.max_players;
            const live = t.current_state !== 'waiting';
            const humans = t.players_count - t.bots_count;
            const seats = Array.from({ length: t.max_players }, (_, i) =>
                `<i class="${i < humans ? 'on' : i < t.players_count ? 'bot' : ''}"></i>`).join('');
            const btn = t.is_seated > 0
                ? `<a href="/?page=poker-room&id=${t.id}" class="btn btn-primary">Revenir</a>`
                : full ? '<span class="btn" aria-disabled="true" style="opacity:.6;cursor:default">Complète</span>'
                       : `<a href="/?page=poker-room&id=${t.id}" class="btn btn-sea">S'asseoir</a>`;
            return `
                <div class="row-card poker-row">
                    <span class="seal seal-gold">${t.big_blind >= 100 ? '♛' : '♠'}</span>
                    <div style="flex:1;min-width:0">
                        <strong>${GH.escape(t.name)}</strong>
                        <span class="badge ${live ? 'badge-success' : ''}" style="margin-left:.35rem">${live ? 'En jeu' : 'En attente'}</span>
                        <div class="meta">Capitaine ${GH.escape(t.host_name)} · blindes ${t.small_blind}/${t.big_blind} · tapis ${Number(t.starting_chips).toLocaleString('fr-FR')} $</div>
                        <div class="poker-seats" title="${t.players_count}/${t.max_players} joueurs${t.bots_count ? `, dont ${t.bots_count} bot(s)` : ''}">${seats}</div>
                    </div>
                    ${btn}
                </div>`;
        }).join('');
    }

    loadLobby();
    setInterval(loadLobby, 5000);
})();
</script>
