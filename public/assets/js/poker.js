/**
 * Table de poker — client.
 * Le serveur fait foi : on lui demande l'état toutes les secondes (sync),
 * ce qui fait aussi avancer les bots, les timers et la main suivante.
 */
const Poker = (function () {
    const root = document.getElementById('poker');
    const TABLE_ID = parseInt(root.dataset.tableId, 10);
    const API = '/api/poker.php';
    const $ = (id) => document.getElementById(id);

    // Sièges vus depuis "ma" place (en bas au centre)
    const SEAT_POSITIONS = [
        { top: '88%', left: '50%' }, { top: '70%', left: '8%' }, { top: '22%', left: '10%' },
        { top: '6%', left: '50%' }, { top: '22%', left: '90%' }, { top: '70%', left: '92%' },
    ];
    const STREETS = {
        waiting: 'En attente de joueurs…', preflop: 'Pré-flop', flop: 'Le flop',
        turn: 'Le turn', river: 'La rivière', showdown: 'Abattage !',
    };

    let state = null;
    let busy = false;
    let joined = false;
    let turnDeadline = 0;
    let turnTimeout = 30;
    let lastBoardKey = '';
    let lastChatId = 0;
    let raiseTouched = false;
    let lastTurnKey = '';

    // ------------------------------------------------------------------
    // Réseau
    // ------------------------------------------------------------------

    async function post(action, body = {}) {
        try {
            const data = await GH.post(`${API}?action=${action}`, { table_id: TABLE_ID, ...body });
            if (data.deleted) return tableGone();
            if (!data.success) {
                toast(data.error || 'Erreur');
                return null;
            }
            render(data);
            return data;
        } catch (e) {
            console.error(e);
            toast('Connexion perdue…');
            return null;
        }
    }

    async function sync() {
        if (busy) return;
        try {
            const data = await GH.get(API, { action: 'sync', table_id: TABLE_ID });
            if (data.deleted) return tableGone();
            if (!data.success) return;

            // Pas encore assis : on prend une place automatiquement
            if (!data.me && !joined) {
                joined = true;
                if (data.table.free_seats) await post('join');
                else toast('Table complète : vous êtes spectateur.');
                return;
            }
            joined = true;
            render(data);
            renderChat(data.chat || []);
        } catch (e) {
            console.error('Sync :', e);
        }
    }

    function tableGone() {
        GH.toast('Cette table a été fermée.', { art: 'bottle' });
        setTimeout(() => { window.location.href = '/?page=poker'; }, 1500);
    }

    function toast(message) {
        const el = $('toast');
        el.textContent = message;
        el.style.display = 'block';
        clearTimeout(toast._t);
        toast._t = setTimeout(() => (el.style.display = 'none'), 3500);
    }

    // ------------------------------------------------------------------
    // Rendu
    // ------------------------------------------------------------------

    function cardHtml(card, size = '', extra = '') {
        if (card === 'back') return `<div class="pcard pcard-back ${size}"></div>`;
        const [value, suit] = card.split('-');
        const color = suit === 'H' || suit === 'D' ? 'red' : 'black';
        const symbol = { H: '♥', D: '♦', S: '♠', C: '♣' }[suit] || suit;
        return `<div class="pcard ${color} ${size} ${extra}"><span>${value}</span><span>${symbol}</span></div>`;
    }

    let lastWinKey = '';
    const ICON = (name) => `<svg class="icon"><use href="#i-${name}"/></svg>`;

    function render(data) {
        state = data;
        const t = data.table;
        const me = data.me;

        $('table-title').innerHTML = `${GH.escape(t.name)}<small>Blindes ${t.small_blind}/${t.big_blind}${t.hand_number ? ' · Main n°' + t.hand_number : ''}</small>`;
        $('pot-amount').textContent = t.pot;

        // Tableau : on ne redessine que si les cartes ont changé (animation de distribution)
        const boardKey = t.board.join(',');
        if (boardKey !== lastBoardKey) {
            const previous = lastBoardKey ? lastBoardKey.split(',').length : 0;
            if (t.board.length > previous) GH.sound('card');
            $('community-cards').innerHTML = t.board
                .map((c, i) => cardHtml(c, '', i >= previous ? 'deal' : ''))
                .join('');
            lastBoardKey = boardKey;
        }

        let feedback = STREETS[t.state] || t.state;
        if (t.state === 'showdown' && t.next_hand_in !== null) feedback += ` — main suivante dans ${t.next_hand_in}s`;
        $('game-feedback').textContent = feedback;

        const banner = $('winner-banner');
        const showBanner = t.winner_msg && (t.state === 'showdown' || t.state === 'waiting');
        banner.style.display = showBanner ? 'inline-block' : 'none';
        if (showBanner) banner.textContent = t.winner_msg;
        const myWin = data.players.find(p => p.is_me && p.won_amount > 0);
        const winKey = t.state === 'showdown' ? `${t.hand_number}` : '';
        if (winKey && winKey !== lastWinKey) {
            lastWinKey = winKey;
            if (myWin) { GH.sound('coin'); GH.coins(Math.min(60, 12 + Math.round(myWin.won_amount / 40))); }
        }

        // Timer du joueur dont c'est le tour
        turnTimeout = t.turn_timeout;
        const turnKey = `${t.hand_number}-${t.state}-${t.turn_pos}`;
        if (t.turn_remaining !== null) {
            if (turnKey !== lastTurnKey || Math.abs(turnDeadline - Date.now() - t.turn_remaining * 1000) > 1500) {
                turnDeadline = Date.now() + t.turn_remaining * 1000;
            }
        } else {
            turnDeadline = 0;
        }
        if (turnKey !== lastTurnKey) raiseTouched = false;
        lastTurnKey = turnKey;

        renderSeats(data);
        renderHud(data);

        // Panneau hôte
        $('host-panel').style.display = t.is_host ? 'flex' : 'none';
        const canStart = ['waiting', 'showdown'].includes(t.state);
        $('btn-host-start').disabled = !canStart;
        $('btn-host-start').textContent = t.state === 'showdown' ? '⏭️ Main suivante' : '🎲 Distribuer';
        $('btn-add-bot').disabled = !t.free_seats;

        const startBtn = $('btn-start');
        if (me && me.can_rebuy) {
            startBtn.style.display = 'block';
            startBtn.textContent = '💰 Se recaver';
            startBtn.onclick = () => post('rebuy');
        } else if (t.is_host && t.state === 'waiting') {
            startBtn.style.display = 'block';
            startBtn.textContent = '🎲 Distribuer les cartes';
            startBtn.onclick = start;
        } else {
            startBtn.style.display = 'none';
        }
    }

    function renderSeats(data) {
        const t = data.table;
        const myPos = data.me ? data.me.position : 0;
        const occupied = new Set(data.players.map(p => p.position));
        let html = '';

        data.players.forEach(p => {
            const view = SEAT_POSITIONS[(p.position - myPos + 6) % 6];
            const isTurn = p.position === t.turn_pos && !['waiting', 'showdown'].includes(t.state);
            const classes = ['seat', p.status];
            if (isTurn) classes.push('active-turn');
            if (!p.online) classes.push('offline');
            if (p.won_amount > 0 && t.state === 'showdown') classes.push('winner');

            let cards = '';
            if (!p.is_me && p.cards.length) {
                cards = `<div class="seat-cards">${p.cards.map(c => cardHtml(c, 'small')).join('')}</div>`;
            }

            let action = p.last_action;
            if (p.status === 'folded' && !action) action = 'Couché';
            if (p.status === 'out' || (p.chips === 0 && !['playing', 'allin'].includes(p.status))) action = 'Éliminé';
            if (p.status === 'waiting' && p.chips > 0) action = 'Prochaine main';
            if (!p.online && !p.is_bot) action = 'Absent';

            const kick = t.is_host && p.is_bot ? `<button class="kick-btn" title="Retirer ce bot" onclick="Poker.kickBot(${p.position})">✕</button>` : '';
            const timer = isTurn && !p.is_bot && turnDeadline ? '<div class="seat-timer"><div data-turn-bar></div></div>' : '';

            html += `
                <div class="${classes.join(' ')}" style="top:${view.top};left:${view.left}">
                    <div class="avatar seal ${p.is_bot ? 'seal-ink' : colorFor(p.name)}">
                        ${p.is_bot ? ICON('skull') : GH.escape(p.name.slice(0, 2).toUpperCase())}
                        ${p.position === t.dealer && t.state !== 'waiting' ? '<div class="dealer-btn">D</div>' : ''}
                        ${kick}
                    </div>
                    ${cards}
                    <div class="seat-info">
                        <div class="seat-name">${p.is_host ? ICON('crown') + ' ' : ''}${GH.escape(p.name)}${p.is_me ? ' (toi)' : ''}</div>
                        <span class="chip-stack">${p.chips.toLocaleString('fr-FR')} $</span>
                        <div class="seat-action">${GH.escape(action)}</div>
                        ${p.hand_text && !p.is_me ? `<div class="seat-hand">${GH.escape(p.hand_text)}</div>` : ''}
                        ${p.won_amount > 0 && t.state === 'showdown' ? `<div class="seat-won">+${p.won_amount} $</div>` : ''}
                        ${timer}
                    </div>
                    ${p.bet > 0 ? `<div class="seat-bet">${p.bet} $</div>` : ''}
                </div>`;
        });

        // Places libres
        for (let pos = 0; pos < 6; pos++) {
            if (occupied.has(pos)) continue;
            const view = SEAT_POSITIONS[(pos - myPos + 6) % 6];
            html += `<div class="seat" style="top:${view.top};left:${view.left}"><div class="empty-seat">Libre</div></div>`;
        }

        const area = $('seats-area');
        if (area.innerHTML !== html) area.innerHTML = html;
    }

    function renderHud(data) {
        const t = data.table;
        const me = data.me;
        const myPlayer = data.players.find(p => p.is_me);

        // Mes cartes
        const hand = myPlayer && myPlayer.cards.length ? myPlayer.cards.map(c => cardHtml(c, 'large')).join('') : '';
        if ($('my-hand').innerHTML !== hand) $('my-hand').innerHTML = hand;
        const evalBadge = $('my-hand-eval');
        evalBadge.style.display = myPlayer && myPlayer.hand_text ? 'block' : 'none';
        if (myPlayer) evalBadge.textContent = myPlayer.hand_text;

        let message = '';
        if (!me) message = 'Vous regardez la partie.';
        else if (t.state === 'waiting') message = t.is_host ? 'Ajoutez des bots ou attendez des joueurs, puis distribuez.' : "En attente du lancement par l'hôte…";
        else if (myPlayer && myPlayer.status === 'waiting') message = 'Vous jouerez à la prochaine main.';
        else if (myPlayer && myPlayer.status === 'folded') message = 'Vous êtes couché.';
        else if (myPlayer && myPlayer.status === 'allin') message = 'Vous êtes à tapis !';
        else if (me && !me.my_turn && ['preflop', 'flop', 'turn', 'river'].includes(t.state)) message = 'En attente des autres joueurs…';
        $('hud-message').textContent = message;

        // Contrôles
        const myTurn = me && me.my_turn;
        $('controls').style.display = myTurn ? 'flex' : 'none';
        if (!myTurn) return;

        $('btn-check').style.display = me.can_check ? '' : 'none';
        $('btn-call').style.display = me.can_check ? 'none' : '';
        $('btn-call').textContent = `Suivre ${me.to_call} $`;
        $('raise-row').style.display = me.can_raise && me.max_raise_to > me.min_raise_to ? 'flex' : 'none';
        $('btn-raise').textContent = t.current_bet > 0 ? 'Relancer' : 'Miser';

        const slider = $('raise-slider');
        slider.min = me.min_raise_to;
        slider.max = me.max_raise_to;
        slider.step = Math.max(1, t.small_blind);
        if (!raiseTouched) syncRaise(me.min_raise_to, true);
    }

    function renderChat(messages) {
        const last = messages.length ? messages[messages.length - 1].id : 0;
        if (last === lastChatId) return;
        lastChatId = last;
        const box = $('chat-history');
        box.innerHTML = messages.map(m =>
            `<div><span class="time">${m.time}</span><strong style="color:#63b3ed">${GH.escape(m.username)} :</strong> ${GH.escape(m.message)}</div>`
        ).join('');
        box.scrollTop = box.scrollHeight;
    }

    function colorFor(text) {
        let hash = 0;
        for (let i = 0; i < text.length; i++) hash = text.charCodeAt(i) + ((hash << 5) - hash);
        return ['', 'seal-sea', 'seal-gold', 'seal-green', 'seal-ink'][Math.abs(hash) % 5];
    }

    // Barre de temps (mise à jour fluide entre deux synchros)
    setInterval(() => {
        if (!turnDeadline) return;
        const remaining = Math.max(0, turnDeadline - Date.now());
        const pct = Math.min(100, remaining / (turnTimeout * 1000) * 100);
        const color = pct > 50 ? '#48bb78' : pct > 25 ? '#ecc94b' : '#e53e3e';
        document.querySelectorAll('[data-turn-bar], #timer-bar').forEach(bar => {
            bar.style.width = pct + '%';
            bar.style.background = color;
        });
    }, 250);

    // ------------------------------------------------------------------
    // Actions
    // ------------------------------------------------------------------

    async function act(move, amount = 0) {
        if (busy) return;
        busy = true;
        $('controls').style.display = 'none';
        await post('move', { move, amount });
        busy = false;
    }

    function syncRaise(value, fromServer = false) {
        if (!state || !state.me) return;
        const me = state.me;
        let v = parseInt(value, 10) || me.min_raise_to;
        v = Math.max(me.min_raise_to, Math.min(me.max_raise_to, v));
        $('raise-slider').value = v;
        $('raise-input').value = v;
        if (!fromServer) raiseTouched = true;
        $('btn-raise').textContent = `${state.table.current_bet > 0 ? 'Relancer à' : 'Miser'} ${v} $`;
    }

    function quickBet(kind) {
        if (!state || !state.me) return;
        const t = state.table;
        const potAfterCall = t.pot + state.me.to_call;
        const target = {
            min: state.me.min_raise_to,
            half: t.current_bet + Math.round(potAfterCall / 2),
            pot: t.current_bet + potAfterCall,
        }[kind];
        syncRaise(target);
    }

    async function start() {
        busy = true;
        await post('start');
        busy = false;
    }

    return {
        move: (m) => act(m),
        raise: () => act('raise', parseInt($('raise-input').value, 10)),
        allIn: () => { if (confirm('Faire TAPIS ?')) act('allin'); },
        quickBet,
        syncRaise: (v) => syncRaise(v),
        start,
        addBot: () => post('add_bot'),
        kickBot: (pos) => post('kick_bot', { position: pos }),
        async leave() {
            if (!confirm('Quitter la table ? Si une main est en cours, vous vous couchez.')) return;
            busy = true;
            await GH.post(`${API}?action=leave`, { table_id: TABLE_ID });
            window.location.href = '/?page=poker';
        },
        sendChat(e) {
            e.preventDefault();
            const input = $('chat-input');
            const message = input.value.trim();
            if (!message) return;
            input.value = '';
            GH.post(`${API}?action=chat`, { table_id: TABLE_ID, message }).then(() => sync());
        },
        init() {
            sync();
            setInterval(sync, 1000);
        },
    };
})();

Poker.init();
