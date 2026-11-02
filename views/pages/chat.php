<div class="container">
    <div class="page-head">
        <div class="page-head-left">
            <div style="width:54px"><?= art('bottle', '') ?></div>
            <div>
                <h1 class="title-underline">La Taverne</h1>
                <p class="hand">on y trinque, on s'y vante, on y reste poli.</p>
            </div>
        </div>
        <span class="badge badge-success" id="onlineCount"><span class="online-dot on"></span> connexion…</span>
    </div>

    <div class="chat-layout">
        <div class="card chat-container">
            <div class="chat-messages" id="chatMessages" aria-live="polite">
                <div class="chat-empty">on tend l'oreille au comptoir…</div>
            </div>
            <div class="chat-input-container">
                <form id="chatForm" class="chat-form">
                    <input type="text" id="chatInput" class="form-input" placeholder="Ton message (500 caractères max)…"
                           maxlength="500" required autocomplete="off">
                    <button type="submit" id="sendBtn" class="btn btn-primary"><?= icon('send') ?><span class="hide-sm">Envoyer</span></button>
                </form>
                <p class="chat-hint">visible par tout le port : reste courtois, matelot !</p>
            </div>
        </div>

        <aside class="chat-side">
            <div class="card">
                <h3 class="mb-1">Au comptoir</h3>
                <ul class="online-list" id="onlineList"></ul>
            </div>
        </aside>
    </div>
</div>

<script>
(function () {
    const box = document.getElementById('chatMessages');
    const input = document.getElementById('chatInput');
    const form = document.getElementById('chatForm');
    const sendBtn = document.getElementById('sendBtn');
    const onlineEl = document.getElementById('onlineCount');
    const onlineList = document.getElementById('onlineList');
    const sealClasses = ['', 'seal-gold', 'seal-sea', 'seal-ink', 'seal-green'];
    let lastId = 0;

    // Même couleur de sceau que côté PHP (crc32 du pseudo en minuscules)
    const crcTable = Array.from({ length: 256 }, (_, n) => {
        let c = n;
        for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1;
        return c >>> 0;
    });
    function crc32(str) {
        let crc = 0xFFFFFFFF;
        for (const byte of new TextEncoder().encode(str)) crc = crcTable[(crc ^ byte) & 0xFF] ^ (crc >>> 8);
        return (crc ^ 0xFFFFFFFF) >>> 0;
    }
    function seal(name, size = 'sm') {
        const parts = name.split(/[_\s.-]+/).filter(Boolean);
        const letters = (parts[0]?.[0] || '?') + (parts[1]?.[0] || '');
        return `<span class="seal seal-${size} ${sealClasses[crc32(name.toLowerCase()) % 5]}">${GH.escape(letters.toUpperCase())}</span>`;
    }

    async function load(forceScroll = false) {
        try {
            const data = await GH.get('/api/chat.php', { after: lastId });
            if (!data.success) return;

            onlineEl.innerHTML = `<span class="online-dot on"></span> ${data.online.length} au port`;
            onlineList.innerHTML = data.online.map(n => `<li>${seal(n)} <a href="/?page=profile&user=${encodeURIComponent(n)}" style="color:inherit;text-decoration:none">${GH.escape(n)}</a></li>`).join('');

            if (!data.messages.length) {
                if (lastId === 0) box.innerHTML = '<div class="chat-empty">la taverne est vide… lance la conversation !</div>';
                return;
            }

            const nearBottom = box.scrollHeight - box.scrollTop <= box.clientHeight + 150;
            if (lastId === 0) box.innerHTML = '';

            let incoming = false;
            for (const msg of data.messages) {
                box.insertAdjacentHTML('beforeend', `
                    <div class="chat-message ${msg.is_me ? 'own-message' : ''}">
                        ${seal(msg.username)}
                        <div class="message-body">
                            <div class="message-header">
                                <span class="message-username">${GH.escape(msg.username)}</span>
                                <span class="message-time">${msg.time}</span>
                            </div>
                            <div class="message-content">${GH.escape(msg.message)}</div>
                        </div>
                    </div>`);
                if (!msg.is_me && lastId > 0) incoming = true;
                lastId = Math.max(lastId, msg.id);
            }
            if (incoming) GH.sound('card');
            if (nearBottom || forceScroll) box.scrollTop = box.scrollHeight;
        } catch (e) {
            console.error('Chat :', e);
        }
    }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const message = input.value.trim();
        if (!message) return;

        sendBtn.disabled = true;
        input.value = '';
        try {
            const res = await GH.post('/api/chat.php', { message });
            if (!res.success) {
                GH.toast(res.error, { art: 'bottle' });
                input.value = message;
            }
            await load(true);
        } catch (err) {
            console.error(err);
            input.value = message;
        }
        setTimeout(() => { sendBtn.disabled = false; input.focus(); }, 1500);
    });

    input.focus();
    load(true);
    setInterval(load, 2500);
})();
</script>
