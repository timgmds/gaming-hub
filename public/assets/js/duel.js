/**
 * Socle commun des duels en ligne (Puissance 4, Échecs).
 *
 *   GH.duel({
 *       api: '/api/echecs.php', game: 'echecs', menu: '/?page=echecs',
 *       roomId, code,                 // depuis l'URL (?id= ou ?code= d'une invitation)
 *       render(data) { … },           // dessine le plateau à chaque synchronisation
 *       onFinish(data) { … },         // optionnel : texte de fin spécifique
 *   });
 *
 * Markup attendu : #duel-waiting, #duel-hud, #duel-code, #duel-opp, #duel-me,
 * #duel-turn, #duel-away, #duel-invite-list (voir views/partials/duel-shell.php).
 */
(function () {
    const REASONS = {
        checkmate: 'Échec et mat',
        connect4: 'Quatre jetons alignés',
        resign: 'Abandon',
        abandon: "L'adversaire a quitté le navire",
        full: 'Grille pleine',
        stalemate: 'Pat',
        draw50: 'Règle des 50 coups',
        material: 'Matériel insuffisant',
        repetition: 'Triple répétition',
        agreement: 'Nulle acceptée',
    };

    GH.duel = function (opts) {
        const $ = id => document.getElementById(id);
        let roomId = opts.roomId || 0;
        let active = true;
        let busy = false;
        let lastStatus = null;
        let timer = null;
        const state = { data: null };

        async function boot() {
            if (!roomId && opts.code) {
                const res = await GH.post(`${opts.api}?action=join_private`, { code: opts.code });
                if (!res.success) {
                    GH.toast(res.error, { art: 'bottle' });
                    setTimeout(() => (location.href = opts.menu), 1800);
                    return;
                }
                roomId = res.room_id;
                history.replaceState(null, '', `?page=${new URLSearchParams(location.search).get('page')}&id=${roomId}`);
            }
            if (!roomId) {
                location.href = opts.menu;
                return;
            }
            await sync();
            timer = setInterval(sync, 1000);
        }

        async function sync() {
            if (!active || busy) return;
            busy = true;
            let data;
            try {
                data = await GH.get(opts.api, { action: 'sync', room_id: roomId });
            } catch (e) {
                busy = false;
                return;
            }
            busy = false;
            if (!data.success) {
                active = false;
                clearInterval(timer);
                GH.toast(data.error || 'Partie introuvable.', { art: 'bottle' });
                setTimeout(() => (location.href = opts.menu), 1500);
                return;
            }
            state.data = data;
            paint(data);
        }

        function paint(data) {
            const waiting = data.status === 'waiting';
            $('duel-waiting').hidden = !waiting;
            $('duel-hud').hidden = waiting;

            if (waiting) {
                if (data.code) {
                    $('duel-code').textContent = data.code;
                    $('duel-code-box').hidden = false;
                } else {
                    $('duel-code-box').hidden = true;
                }
                if (lastStatus !== 'waiting') loadInviteList(data.code);
            } else {
                if (lastStatus === 'waiting') {
                    GH.sound('notify');
                    GH.toast(`${data.opponent} est monté à bord !`, { art: 'ship' });
                }
                $('duel-opp').innerHTML = `${GH.escape(data.opponent || '…')} <small>${data.opponent_elo ?? ''} ELO</small>`;
                $('duel-me').innerHTML = `Toi <small>${data.my_elo} ELO</small>`;
                const turn = $('duel-turn');
                if (data.status === 'playing') {
                    turn.textContent = data.my_turn ? "À toi de jouer !" : `${data.opponent} réfléchit…`;
                    turn.className = 'game-status ' + (data.my_turn ? 'my-turn' : '');
                    if (data.my_turn && lastStatus === 'playing' && !state.wasMyTurn) GH.sound('notify');
                } else {
                    turn.textContent = 'Partie terminée';
                    turn.className = 'game-status';
                }
                state.wasMyTurn = data.my_turn;

                const away = $('duel-away');
                if (data.status === 'playing' && data.opponent_away >= 15) {
                    away.hidden = false;
                    away.querySelector('span').textContent = data.can_claim
                        ? `${data.opponent} ne répond plus depuis ${data.opponent_away} s.`
                        : `${data.opponent} semble absent (${data.opponent_away} s)…`;
                    away.querySelector('button').hidden = !data.can_claim;
                } else {
                    away.hidden = true;
                }
            }

            opts.render(data);

            if (data.status === 'finished' && lastStatus !== 'finished') {
                finish(data);
            }
            lastStatus = data.status;
        }

        function finish(data) {
            active = false;
            clearInterval(timer);
            const won = data.winner === 'me';
            const reason = REASONS[data.reason] || '';
            const delta = data.elo_delta === null || data.elo_delta === undefined ? '' : ` · ELO ${data.elo_delta >= 0 ? '+' : ''}${data.elo_delta}`;
            if (!won) GH.sound(data.is_draw ? 'coin' : 'lose'); else GH.sound('win');
            setTimeout(() => GH.celebrate({
                won,
                art: data.is_draw ? 'token-anchor' : won ? 'chest-open' : 'chest-closed',
                title: data.is_draw ? 'Match nul' : won ? 'Victoire !' : 'Défaite…',
                text: `${reason}${delta}`,
                actions: `<a class="btn btn-primary" href="${opts.menu}">Nouvelle partie</a><a class="btn" href="/?page=leaderboard&game=elo-${opts.game}">Classement ELO</a>`,
            }), 500);
        }

        async function loadInviteList(code) {
            const box = $('duel-invite-list');
            if (!box) return;
            const data = await GH.get('/api/friends.php', { action: 'list' });
            if (!data.success || !data.friends.length) {
                box.innerHTML = '<p class="hand">pas encore d\'équipage… <a href="/?page=crew">recrute des amis</a> pour les défier en un clic.</p>';
                return;
            }
            box.innerHTML = data.friends.map(f => `
                <div class="row-card">
                    <span class="seal seal-sm">${GH.escape(f.username[0].toUpperCase())}</span>
                    <div class="row-main"><div class="row-title">${GH.escape(f.username)}</div>
                    <div class="row-sub"><span class="online-dot ${f.online ? 'on' : ''}"></span> ${f.online ? 'au port' : 'en mer'}</div></div>
                    <button class="btn btn-sm btn-gold" data-duel-invite="${f.id}" ${code ? '' : 'disabled title="Salle publique : crée une salle privée pour inviter"'}>Inviter</button>
                </div>`).join('');
        }

        // --- Actions ---
        document.addEventListener('click', async (e) => {
            const inv = e.target.closest('[data-duel-invite]');
            if (inv) {
                inv.disabled = true;
                const res = await GH.post('/api/friends.php?action=invite', { user_id: +inv.dataset.duelInvite, game: opts.game, code: state.data?.code });
                GH.toast(res.success ? 'Invitation envoyée !' : res.error, { art: res.success ? 'wax-seal' : 'bottle' });
                inv.textContent = res.success ? 'Invité ✓' : 'Inviter';
                if (!res.success) inv.disabled = false;
                return;
            }
            if (e.target.closest('[data-duel-copy]')) {
                GH.copy(`${location.origin}/?page=${new URLSearchParams(location.search).get('page')}&code=${state.data?.code}`);
                return;
            }
            if (e.target.closest('[data-duel-claim]')) {
                const res = await GH.post(`${opts.api}?action=claim`, { room_id: roomId });
                if (!res.success) GH.toast(res.error, { art: 'bottle' });
                active = true;
                sync();
                return;
            }
            if (e.target.closest('[data-duel-leave]')) {
                const playing = state.data && state.data.status === 'playing';
                if (playing && !confirm('Abandonner la partie ? Tu perds par forfait (et de l\'ELO).')) return;
                active = false;
                await GH.post(`${opts.api}?action=leave`, { room_id: roomId });
                location.href = opts.menu;
            }
        });

        // Fermer l'onglet ne fait abandonner que les salles encore en attente
        window.addEventListener('pagehide', () => {
            if (active && roomId && state.data && state.data.status === 'waiting') {
                GH.beacon(`${opts.api}?action=leave`, { room_id: roomId, soft: 1 });
            }
        });

        boot();

        return {
            get roomId() { return roomId; },
            get data() { return state.data; },
            /** Envoie une action de jeu puis resynchronise */
            async act(action, body = {}) {
                const res = await GH.post(`${opts.api}?action=${action}`, { room_id: roomId, ...body });
                if (!res.success) {
                    GH.sound('error');
                    GH.toast(res.error, { art: 'bottle', duration: 2500 });
                }
                await sync();
                return res;
            },
            sync,
        };
    };
})();
