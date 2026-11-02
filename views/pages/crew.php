<?php
$me = getUserId();
$friends = friendsOf($me);
$pending = pendingFriendRequests($me);
$sent = sentFriendRequests($me);
?>
<div class="container container-narrow">
    <div class="page-head">
        <div>
            <p class="eyebrow">Ton navire</p>
            <h1 class="title-underline">Équipage</h1>
            <p class="hand">recrute tes potes, défie-les en un clic.</p>
        </div>
        <div style="width:90px"><?= art('wax-seal', '') ?></div>
    </div>

    <div class="card">
        <h3 class="mb-1">Recruter un matelot</h3>
        <div class="form-group" style="margin-bottom:.5rem;position:relative">
            <label for="crew-search">Pseudo</label>
            <input type="search" id="crew-search" placeholder="Tape au moins 2 lettres…" autocomplete="off">
        </div>
        <div class="stack" id="crew-results"></div>
    </div>

    <?php if ($pending): ?>
        <div class="card card-sea">
            <h3 class="mb-1">Ils veulent embarquer (<?= count($pending) ?>)</h3>
            <div class="stack">
                <?php foreach ($pending as $p): ?>
                    <div class="row-card friend-row">
                        <?= avatar($p['username']) ?>
                        <div class="row-main"><div class="row-title"><?= e($p['username']) ?></div><div class="row-sub">demande <?= strtolower(timeAgo($p['created_at'])) ?></div></div>
                        <div class="row-actions">
                            <button class="btn btn-sm btn-success" data-friend="accept" data-id="<?= (int) $p['id'] ?>"><?= icon('check') ?>Accepter</button>
                            <button class="btn btn-sm" data-friend="decline" data-id="<?= (int) $p['id'] ?>">Refuser</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-head">
            <h2>Mes matelots (<?= count($friends) ?>)</h2>
            <span class="muted" id="online-count"><?= count(array_filter($friends, fn ($f) => $f['online'])) ?> au port</span>
        </div>
        <?php if (!$friends): ?>
            <div class="empty-state">
                <div style="width:110px;margin:0 auto 1rem"><?= art('ship', '') ?></div>
                <p class="hand">un navire sans équipage, ça ne va pas bien loin…</p>
                <p class="muted">Cherche le pseudo de tes amis ci-dessus pour les recruter.</p>
            </div>
        <?php else: ?>
            <div class="stack">
                <?php foreach ($friends as $f): ?>
                    <div class="row-card friend-row">
                        <?= avatar($f['username']) ?>
                        <div class="row-main">
                            <a class="row-title" href="/?page=profile&amp;user=<?= e(urlencode($f['username'])) ?>" style="color:inherit;text-decoration:none"><?= e($f['username']) ?></a>
                            <div class="row-sub"><span class="online-dot <?= $f['online'] ? 'on' : '' ?>"></span> <?= $f['online'] ? 'au port' : 'en mer · ' . e(strtolower(timeAgo($f['last_seen']))) ?></div>
                        </div>
                        <div class="row-actions">
                            <button class="btn btn-sm btn-gold" data-invite="echecs" data-user="<?= (int) $f['id'] ?>" title="Défier aux échecs"><?= icon('sword') ?>Échecs</button>
                            <button class="btn btn-sm btn-sea" data-invite="puissance4" data-user="<?= (int) $f['id'] ?>" title="Défier au Puissance 4">P4</button>
                            <button class="btn btn-sm btn-icon" data-remove="<?= (int) $f['id'] ?>" data-name="<?= e($f['username']) ?>" title="Retirer de l'équipage"><?= icon('x') ?></button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($sent): ?>
        <div class="card card-flat">
            <h3 class="mb-1">Demandes envoyées</h3>
            <div class="pills">
                <?php foreach ($sent as $s): ?><span class="pill"><?= icon('clock') ?><?= e($s['username']) ?></span><?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    const input = document.getElementById('crew-search');
    const results = document.getElementById('crew-results');
    let timer = null;

    const labels = {
        friend: '<span class="badge badge-success">Dans l\'équipage</span>',
        sent: '<span class="badge badge-gold">Demande envoyée</span>',
        received: '<span class="badge badge-sea">T\'a demandé !</span>',
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const q = input.value.trim();
            if (q.length < 2) { results.innerHTML = ''; return; }
            const data = await GH.get('/api/friends.php', { action: 'search', q });
            if (!data.success) return;
            results.innerHTML = data.users.length ? data.users.map(u => `
                <div class="row-card">
                    <span class="seal seal-sm">${GH.escape(u.username[0].toUpperCase())}</span>
                    <div class="row-main"><a class="row-title" style="color:inherit;text-decoration:none" href="/?page=profile&user=${encodeURIComponent(u.username)}">${GH.escape(u.username)}</a></div>
                    ${labels[u.relation] || `<button class="btn btn-sm btn-primary" data-add="${GH.escape(u.username)}">Recruter</button>`}
                </div>`).join('') : '<p class="hand">aucun pirate à ce nom…</p>';
        }, 250);
    });

    document.addEventListener('click', async (e) => {
        const add = e.target.closest('[data-add]');
        if (add) {
            add.disabled = true;
            const res = await GH.post('/api/friends.php?action=request', { username: add.dataset.add });
            GH.toast(res.success ? res.message : res.error, { art: res.success ? 'wax-seal' : 'bottle' });
            if (res.success) setTimeout(() => location.reload(), 900);
            else add.disabled = false;
            return;
        }
        const act = e.target.closest('.friend-row [data-friend]');
        if (act) {
            act.disabled = true;
            const res = await GH.post(`/api/friends.php?action=${act.dataset.friend}`, { id: +act.dataset.id });
            GH.toast(res.success ? res.message : res.error, { art: res.success ? 'wax-seal' : 'bottle' });
            setTimeout(() => location.reload(), 900);
            return;
        }
        const rm = e.target.closest('[data-remove]');
        if (rm) {
            if (!confirm(`Débarquer ${rm.dataset.name} de ton équipage ?`)) return;
            await GH.post('/api/friends.php?action=remove', { user_id: +rm.dataset.remove });
            rm.closest('.row-card').remove();
            return;
        }
        const inv = e.target.closest('[data-invite]');
        if (inv) {
            inv.disabled = true;
            const res = await GH.post('/api/friends.php?action=invite', { user_id: +inv.dataset.user, game: inv.dataset.invite });
            if (res.success) location.href = res.redirect;
            else { GH.toast(res.error, { art: 'bottle' }); inv.disabled = false; }
        }
    });
})();
</script>
