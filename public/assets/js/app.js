/**
 * Gaming Hub — utilitaires communs à toutes les pages.
 *   GH.get('/api/chat.php', {after: 12})
 *   GH.post('/api/score.php', {game: '2048', score: 1500})
 *   GH.saveScore('2048', {score, won, duration})
 *   GH.sound('coin')  GH.toast('Texte')  GH.celebrate({title, text})  GH.modal(html)
 *   GH.seeded(1234)  → générateur pseudo-aléatoire reproductible (défi du jour)
 * Les requêtes POST envoient automatiquement le jeton CSRF.
 */
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const store = {
        get(key, fallback = null) { try { const v = localStorage.getItem('gh.' + key); return v === null ? fallback : JSON.parse(v); } catch (e) { return fallback; } },
        set(key, value) { try { localStorage.setItem('gh.' + key, JSON.stringify(value)); } catch (e) { /* stockage indisponible */ } },
    };

    async function request(url, options) {
        const res = await fetch(url, options);
        let data;
        try {
            data = await res.json();
        } catch (e) {
            throw new Error('Réponse invalide du serveur (' + res.status + ')');
        }
        if (res.status === 401) {
            window.location.href = '/?page=login';
        }
        return data;
    }

    // ------------------------------------------------------------------
    // Sons (générés avec Web Audio : aucun fichier à télécharger)
    // ------------------------------------------------------------------
    let audioCtx = null;
    function ctx() {
        if (!audioCtx) {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return null;
            audioCtx = new AC();
        }
        if (audioCtx.state === 'suspended') audioCtx.resume();
        return audioCtx;
    }

    function tone(c, { freq = 440, to = null, type = 'sine', at = 0, dur = 0.12, vol = 0.18 }) {
        const o = c.createOscillator();
        const g = c.createGain();
        const t = c.currentTime + at;
        o.type = type;
        o.frequency.setValueAtTime(freq, t);
        if (to) o.frequency.exponentialRampToValueAtTime(to, t + dur);
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(vol, t + 0.01);
        g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
        o.connect(g).connect(c.destination);
        o.start(t);
        o.stop(t + dur + 0.02);
    }

    function noise(c, { at = 0, dur = 0.08, vol = 0.2, freq = 1800 }) {
        const len = Math.floor(c.sampleRate * dur);
        const buf = c.createBuffer(1, len, c.sampleRate);
        const data = buf.getChannelData(0);
        for (let i = 0; i < len; i++) data[i] = (Math.random() * 2 - 1) * (1 - i / len);
        const src = c.createBufferSource();
        const filter = c.createBiquadFilter();
        const g = c.createGain();
        filter.type = 'bandpass';
        filter.frequency.value = freq;
        g.gain.value = vol;
        src.buffer = buf;
        src.connect(filter).connect(g).connect(c.destination);
        src.start(c.currentTime + at);
    }

    const SOUNDS = {
        click: c => tone(c, { freq: 620, to: 520, type: 'triangle', dur: 0.06, vol: 0.12 }),
        move: c => { noise(c, { dur: 0.05, vol: 0.35, freq: 900 }); tone(c, { freq: 180, type: 'sine', dur: 0.08, vol: 0.15 }); },
        drop: c => { tone(c, { freq: 500, to: 160, type: 'triangle', dur: 0.18, vol: 0.18 }); noise(c, { at: 0.16, dur: 0.06, vol: 0.3, freq: 600 }); },
        card: c => noise(c, { dur: 0.07, vol: 0.3, freq: 3200 }),
        coin: c => { tone(c, { freq: 988, type: 'square', dur: 0.08, vol: 0.06 }); tone(c, { freq: 1319, type: 'square', at: 0.08, dur: 0.22, vol: 0.06 }); },
        win: c => [523, 659, 784, 1047].forEach((f, i) => tone(c, { freq: f, type: 'triangle', at: i * 0.11, dur: 0.28, vol: 0.16 })),
        lose: c => [392, 349, 311, 262].forEach((f, i) => tone(c, { freq: f, type: 'sawtooth', at: i * 0.16, dur: 0.3, vol: 0.06 })),
        notify: c => { tone(c, { freq: 880, type: 'sine', dur: 0.12, vol: 0.12 }); tone(c, { freq: 1175, type: 'sine', at: 0.1, dur: 0.18, vol: 0.12 }); },
        error: c => tone(c, { freq: 220, to: 160, type: 'square', dur: 0.15, vol: 0.06 }),
        boom: c => { noise(c, { dur: 0.5, vol: 0.6, freq: 300 }); tone(c, { freq: 120, to: 40, type: 'sine', dur: 0.5, vol: 0.3 }); },
        splash: c => noise(c, { dur: 0.35, vol: 0.25, freq: 1400 }),
    };

    // ------------------------------------------------------------------
    // Générateur pseudo-aléatoire reproductible (mulberry32)
    // ------------------------------------------------------------------
    function seeded(seed) {
        let a = seed >>> 0;
        return function () {
            a = (a + 0x6D2B79F5) >>> 0;
            let t = a;
            t = Math.imul(t ^ (t >>> 15), t | 1);
            t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
            return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
        };
    }

    function escape(text) {
        return String(text ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function asset(name) {
        return `/assets/img/art/${name}.webp`;
    }

    window.GH = {
        csrf,
        store,
        escape,
        seeded,
        asset,

        /** Réglages du mode « défi du jour » (injectés par la page) ou null */
        daily: window.GH_DAILY || null,

        /** Aléatoire du jeu : graine commune en défi du jour (sauf jeu évalué par le serveur), sinon Math.random */
        random: window.GH_DAILY && window.GH_DAILY.seed !== undefined ? seeded(window.GH_DAILY.seed) : Math.random,

        get(url, params = {}) {
            const qs = new URLSearchParams(params).toString();
            return request(qs ? `${url}${url.includes('?') ? '&' : '?'}${qs}` : url, {
                headers: { 'Accept': 'application/json' },
            });
        },

        post(url, body = {}) {
            return request(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrf,
                },
                body: JSON.stringify(body),
            });
        },

        /** Envoi "fire and forget" qui survit à la fermeture de la page */
        beacon(url, body = {}) {
            const blob = new Blob([JSON.stringify({ ...body, _csrf: csrf })], { type: 'application/json' });
            return navigator.sendBeacon(url, blob);
        },

        /**
         * Sauvegarde le résultat d'une partie solo (+ défi du jour si actif).
         * Affiche les sceaux débloqués et fête les victoires.
         */
        saveScore(game, { score = 0, won = false, duration = 0, attempts = 0 } = {}) {
            const daily = this.daily && this.daily.game === game && !this.daily.done;
            this.gameOverFx(won, daily);
            return this.post('/api/score.php', {
                game, score: Math.round(score), won: !!won, duration: Math.round(duration), attempts, daily,
            })
                .then(data => this.showResult(data, daily))
                .catch(err => console.error('Erreur réseau (score) :', err));
        },

        /** Pièces et son de fin de partie */
        gameOverFx(won, daily) {
            if (won) this.coins(daily ? 60 : 36);
            this.sound(won ? 'win' : 'lose');
        },

        /** Résultat enregistré par le serveur (score.php ou défi évalué par le serveur) : rang du jour, sceaux */
        showResult(data, daily) {
            if (!data.success) {
                console.error('Score non sauvegardé :', data.error);
                if (daily) this.toast(data.error, { art: 'bottle' });
                return data;
            }
            if (daily && data.daily) {
                this.daily.done = true;
                this.toast(`Défi n°${this.daily.number} : ${data.daily.rank}ᵉ sur ${data.daily.players} · série de ${data.daily.streak} jour${data.daily.streak > 1 ? 's' : ''} 🔥`,
                    { art: 'compass', link: '/?page=daily', linkLabel: 'Classement' });
            }
            (data.achievements || []).forEach((a, i) => setTimeout(() => this.achievement(a), 900 + i * 1600));
            return data;
        },

        // ------------------------------------------------------------------
        // Sons
        // ------------------------------------------------------------------
        muted: store.get('muted', false),

        sound(name) {
            if (this.muted || !SOUNDS[name]) return;
            try {
                const c = ctx();
                if (c) SOUNDS[name](c);
            } catch (e) { /* audio indisponible */ }
        },

        toggleSound() {
            this.muted = !this.muted;
            store.set('muted', this.muted);
            document.querySelectorAll('[data-sound-toggle]').forEach(btn => {
                btn.innerHTML = `<svg class="icon"><use href="#i-${this.muted ? 'mute' : 'sound'}"/></svg>`;
                btn.title = this.muted ? 'Activer le son' : 'Couper le son';
            });
            if (!this.muted) this.sound('click');
        },

        // ------------------------------------------------------------------
        // Toasts, modales, fêtes
        // ------------------------------------------------------------------
        toast(text, { art = null, seal = null, link = null, linkLabel = 'Voir', duration = 5000, html = false } = {}) {
            let zone = document.querySelector('.toast-zone');
            if (!zone) {
                zone = document.createElement('div');
                zone.className = 'toast-zone';
                zone.setAttribute('role', 'status');
                document.body.appendChild(zone);
            }
            const el = document.createElement('div');
            el.className = 'toast';
            const visual = art
                ? `<img src="${asset(art)}" alt="" width="40" height="40" style="object-fit:contain">`
                : seal ? `<span class="seal seal-sm">${escape(seal)}</span>` : '';
            el.innerHTML = `${visual}<span>${html ? text : escape(text)}</span>${link ? `<a class="btn btn-sm btn-gold" href="${escape(link)}">${escape(linkLabel)}</a>` : ''}`;
            zone.appendChild(el);
            setTimeout(() => {
                el.classList.add('out');
                setTimeout(() => el.remove(), 320);
            }, duration);
            return el;
        },

        achievement(a) {
            this.sound('coin');
            this.toast(`<b>Nouveau sceau !</b><br>${escape(a.name)} <small class="muted">— ${escape(a.desc)}</small>`,
                { html: true, link: '/?page=profile#sceaux', linkLabel: 'Voir', duration: 6500 });
            const img = document.querySelector('.toast-zone .toast:last-child');
            if (img) img.insertAdjacentHTML('afterbegin', `<img src="${escape(a.art)}" alt="" width="44" height="44" style="object-fit:contain">`);
        },

        /** Modale parchemin ; renvoie {el, close} */
        modal(inner, { onClose = null, closable = true } = {}) {
            const back = document.createElement('div');
            back.className = 'modal-backdrop';
            back.innerHTML = `<div class="modal" role="dialog" aria-modal="true">${closable ? '<button class="btn btn-icon btn-sm modal-close" aria-label="Fermer"><svg class="icon"><use href="#i-x"/></svg></button>' : ''}${inner}</div>`;
            const close = () => {
                back.remove();
                document.removeEventListener('keydown', onKey);
                if (onClose) onClose();
            };
            const onKey = e => { if (e.key === 'Escape' && closable) close(); };
            back.addEventListener('click', e => {
                if ((e.target === back && closable) || e.target.closest('.modal-close') || e.target.closest('[data-close]')) close();
            });
            document.addEventListener('keydown', onKey);
            document.body.appendChild(back);
            back.querySelector('.modal .btn:not(.modal-close)')?.focus();
            return { el: back, close };
        },

        /** Pluie de pièces d'or */
        coins(count = 40) {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            const burst = document.createElement('div');
            burst.className = 'coin-burst';
            for (let i = 0; i < count; i++) {
                const coin = document.createElement('i');
                const size = 12 + Math.random() * 14;
                coin.style.left = Math.random() * 100 + 'vw';
                coin.style.width = coin.style.height = size + 'px';
                coin.style.animationDuration = (1.6 + Math.random() * 1.6) + 's';
                coin.style.animationDelay = (Math.random() * 0.6) + 's';
                burst.appendChild(coin);
            }
            document.body.appendChild(burst);
            setTimeout(() => burst.remove(), 4000);
        },

        /** Grande modale de fin de partie */
        celebrate({ title = 'Victoire !', text = '', art = 'chest-open', won = true, actions = '' } = {}) {
            if (won) this.coins(50);
            return this.modal(`
                <div class="modal-art"><img src="${asset(art)}" alt=""></div>
                <h2>${escape(title)}</h2>
                <p class="hand">${escape(text)}</p>
                <div class="modal-actions">${actions || '<button class="btn btn-primary" data-close>Continuer</button>'}</div>`);
        },

        /** Affiche les règles d'un jeu (contenu dans <template id="rules-tpl">) */
        rules() {
            const tpl = document.getElementById('rules-tpl');
            if (tpl) this.modal(`<div class="rules">${tpl.innerHTML}</div><div class="modal-actions"><button class="btn btn-primary" data-close>Compris, capitaine !</button></div>`);
        },

        copy(text) {
            navigator.clipboard?.writeText(text).then(() => this.toast('Copié !', { art: 'quill', duration: 2000 }));
        },
    };

    // ------------------------------------------------------------------
    // Interface commune : son, règles, notifications
    // ------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', () => {
        // Bouton son
        document.querySelectorAll('[data-sound-toggle]').forEach(btn => {
            btn.innerHTML = `<svg class="icon"><use href="#i-${GH.muted ? 'mute' : 'sound'}"/></svg>`;
            btn.title = GH.muted ? 'Activer le son' : 'Couper le son';
            btn.addEventListener('click', () => GH.toggleSound());
        });
        document.querySelectorAll('[data-rules]').forEach(btn => btn.addEventListener('click', () => GH.rules()));

        // Petit « clic » sur les boutons
        document.addEventListener('click', e => {
            if (e.target.closest('.btn, .pill, .nav-tool')) GH.sound('click');
        });

        initNotifications();

        // Application installable (PWA)
        if ('serviceWorker' in navigator && location.protocol !== 'file:') {
            navigator.serviceWorker.register('/sw.js').catch(() => {});
        }
    });

    function initNotifications() {
        const bell = document.querySelector('[data-notif-bell]');
        if (!bell) return;
        const count = bell.querySelector('.count');
        let lastId = store.get('notif.last', 0);
        let panel = null;

        function setCount(n) {
            count.textContent = n > 9 ? '9+' : (n || '');
            count.dataset.n = n;
            document.title = document.title.replace(/^\(\d+\+?\) /, '');
            if (n > 0) document.title = `(${n > 9 ? '9+' : n}) ${document.title}`;
        }

        async function poll() {
            if (document.hidden) return;
            try {
                const data = await GH.get('/api/notifications.php', { count: 1, since: lastId });
                if (!data.success) return;
                setCount(data.unread);
                if (data.latest && data.last_id > lastId && lastId > 0) {
                    GH.sound('notify');
                    const n = data.latest;
                    const action = n.actions.find(a => a.href);
                    GH.toast(n.text, { html: true, seal: n.from ? n.from[0].toUpperCase() : '⚓', link: action ? action.href : n.link, linkLabel: action ? action.label : 'Voir' });
                }
                lastId = Math.max(lastId, data.last_id);
                store.set('notif.last', lastId);
            } catch (e) { /* hors ligne */ }
        }

        function itemHtml(n) {
            const actions = n.actions.map(a => a.href
                ? `<a class="btn btn-sm btn-gold" href="${escape(a.href)}">${escape(a.label)}</a>`
                : `<button class="btn btn-sm ${a.action === 'accept' ? 'btn-success' : ''}" data-friend="${a.action}" data-id="${a.id}">${escape(a.label)}</button>`).join('');
            const body = `${n.text}<time>${escape(n.time)}</time>${actions ? `<div class="notif-actions">${actions}</div>` : ''}`;
            return `<div class="notif-item ${n.unread ? 'unread' : ''}">
                <span class="seal seal-sm ${n.type === 'achievement' ? 'seal-gold' : n.type === 'invite' ? '' : 'seal-sea'}">${n.from ? escape(n.from[0].toUpperCase()) : '★'}</span>
                <div>${n.link && !actions ? `<a href="${escape(n.link)}" style="color:inherit;text-decoration:none">${body}</a>` : body}</div>
            </div>`;
        }

        async function openPanel() {
            if (panel) { panel.remove(); panel = null; return; }
            panel = document.createElement('div');
            panel.className = 'notif-panel';
            panel.innerHTML = '<header><strong>Messages du port</strong><button class="link-btn" data-clear>Tout effacer</button></header><div class="notif-list"><div class="notif-empty">Lecture des parchemins…</div></div>';
            bell.parentElement.appendChild(panel);
            const data = await GH.get('/api/notifications.php');
            const list = panel?.querySelector('.notif-list');
            if (!list) return;
            list.innerHTML = data.items?.length ? data.items.map(itemHtml).join('') : '<div class="notif-empty">Aucune bouteille à la mer…</div>';
            GH.post('/api/notifications.php?action=read').then(r => setCount(r.unread || 0));
        }

        bell.addEventListener('click', e => { e.stopPropagation(); openPanel(); });
        document.addEventListener('click', async e => {
            const btn = e.target.closest('.notif-panel [data-friend]');
            if (btn) {
                btn.disabled = true;
                const res = await GH.post(`/api/friends.php?action=${btn.dataset.friend}`, { id: +btn.dataset.id });
                GH.toast(res.success ? res.message : res.error, { art: res.success ? 'wax-seal' : 'bottle' });
                btn.closest('.notif-actions').innerHTML = res.success ? '<span class="badge badge-success">Fait</span>' : '';
                return;
            }
            if (e.target.closest('[data-clear]')) {
                await GH.post('/api/notifications.php?action=clear');
                panel.querySelector('.notif-list').innerHTML = '<div class="notif-empty">Pont nettoyé !</div>';
                return;
            }
            if (panel && !e.target.closest('.notif-panel')) { panel.remove(); panel = null; }
        });

        poll();
        setInterval(poll, 15000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    }
})();
