<?php
$db = getDB();
$meId = getUserId();

// Profil d'un autre joueur : /?page=profile&user=Pseudo
$requested = trim((string) ($_GET['user'] ?? ''));
if ($requested !== '' && strcasecmp($requested, getUsername() ?? '') !== 0) {
    $user = $db->fetch('SELECT id, username, avatar_url, is_admin, created_at, last_login FROM users WHERE username = ?', [$requested]);
    if (!$user) {
        flash('profile_error', 'Aucun pirate ne porte ce nom.');
        redirect('/?page=profile');
    }
    $isMe = false;
} else {
    $user = currentUser();
    $isMe = true;
}
$userId = (int) $user['id'];

// Réglages du compte (POST → redirection → GET)
if ($isMe && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        flash('profile_error', 'Formulaire expiré, réessaie.');
    } elseif (($_POST['action'] ?? '') === 'password') {
        $err = changePassword($userId, (string) ($_POST['current'] ?? ''), (string) ($_POST['new'] ?? ''), (string) ($_POST['confirm'] ?? ''));
        flash($err ? 'profile_error' : 'profile_success', $err ?? 'Mot de passe changé.');
    } elseif (($_POST['action'] ?? '') === 'email') {
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($email !== '' && !isValidEmail($email)) {
            flash('profile_error', 'Adresse email invalide.');
        } elseif ($email !== '' && $db->value('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $userId])) {
            flash('profile_error', 'Cet email est déjà utilisé.');
        } else {
            $db->execute('UPDATE users SET email = ? WHERE id = ?', [$email ?: null, $userId]);
            flash('profile_success', 'Email mis à jour.');
        }
    }
    redirect('/?page=profile#reglages');
}

$success = flash('profile_success');
$error = flash('profile_error');

$stats = getUserStats($userId);
$games = gameRegistry();
$seals = userAchievements($userId);
$unlocked = array_filter($seals, fn ($s) => $s['unlocked_at'] !== null);
$totalGames = array_sum(array_column($stats, 'played'));
$totalWins = array_sum(array_column($stats, 'won'));
$totalTime = array_sum(array_column($stats, 'total_time'));
$winRate = $totalGames > 0 ? round($totalWins / $totalGames * 100) : 0;
$elo = ['echecs' => ratingGet($userId, 'echecs'), 'puissance4' => ratingGet($userId, 'puissance4')];
$bestElo = max($elo['echecs']['rating'], $elo['puissance4']['rating']);
$rank = ratingRank($bestElo);
$friendship = $isMe ? null : friendship($meId, $userId);
$online = (bool) $db->value('SELECT 1 FROM user_activity WHERE user_id = ? AND last_seen > NOW() - INTERVAL 5 MINUTE', [$userId]);

$recent = $db->fetchAll(
    'SELECT game_type, score, won, duration, created_at FROM score_history
     WHERE user_id = ? ORDER BY id DESC LIMIT 8',
    [$userId]
);
?>
<section class="profile-hero">
    <div class="sea-edge">
        <div class="sea">
            <div class="profile-hero-inner">
                <?= avatar($user['username'], 'xl', $user['avatar_url'] ?: null) ?>
                <div>
                    <h1><?= e($user['username']) ?></h1>
                    <p class="hand"><?= e($rank['label']) ?> · à bord depuis le <?= date('d/m/Y', strtotime($user['created_at'])) ?></p>
                    <span class="badge <?= $online ? 'badge-success' : '' ?>"><span class="online-dot <?= $online ? 'on' : '' ?>"></span><?= $online ? 'Au port' : 'En mer · ' . e(strtolower(timeAgo($user['last_login']))) ?></span>
                    <?php if ($user['is_admin']): ?><span class="badge badge-gold">Capitaine (admin)</span><?php endif; ?>
                </div>
                <div class="profile-actions">
                    <?php if ($isMe): ?>
                        <a href="/?page=crew" class="btn btn-sea"><?= icon('crew') ?>Mon équipage</a>
                        <form method="POST" action="/?page=logout" class="inline-form">
                            <?= csrfField() ?>
                            <button type="submit" class="btn"><?= icon('logout') ?>Débarquer</button>
                        </form>
                    <?php elseif ($friendship && $friendship['status'] === 'accepted'): ?>
                        <button class="btn btn-gold" data-invite="echecs" data-user="<?= $userId ?>"><?= icon('sword') ?>Défier aux échecs</button>
                        <button class="btn" data-invite="puissance4" data-user="<?= $userId ?>">Puissance 4</button>
                    <?php elseif ($friendship): ?>
                        <span class="badge badge-gold">Demande en attente</span>
                    <?php else: ?>
                        <button class="btn btn-gold" data-add-friend="<?= e($user['username']) ?>"><?= icon('plus') ?>Recruter dans l'équipage</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="container">
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="stat-chips mb-1">
        <div class="stat-chip"><strong><?= $totalGames ?></strong><span>parties</span></div>
        <div class="stat-chip"><strong><?= $totalWins ?></strong><span>victoires</span></div>
        <div class="stat-chip"><strong><?= $winRate ?>%</strong><span>réussite</span></div>
        <div class="stat-chip"><strong><?= e(formatDuration($totalTime)) ?></strong><span>en mer</span></div>
        <div class="stat-chip"><strong><?= count($unlocked) ?>/<?= count($seals) ?></strong><span>sceaux</span></div>
    </div>

    <div class="card mt-2" id="sceaux">
        <div class="card-head">
            <h2>Sceaux</h2>
            <span class="hand"><?= count($unlocked) === count($seals) ? 'collection complète, chapeau bas !' : 'chaque sceau se gagne à la sueur du front' ?></span>
        </div>
        <div class="seal-grid">
            <?php foreach ($seals as $code => $s): ?>
                <div class="seal-item <?= $s['unlocked_at'] ? '' : 'locked' ?>" title="<?= e($s['desc']) ?>">
                    <div class="seal-art"><?= art($s['art'], '') ?></div>
                    <span><?= e($s['name']) ?></span>
                    <small class="muted"><?= $s['unlocked_at'] ? date('d/m/Y', strtotime($s['unlocked_at'])) : e($s['desc']) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="games-list mb-1" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
        <?php foreach (['echecs' => ['Échecs en ligne', 'token-tower'], 'puissance4' => ['Puissance 4 en ligne', 'token-anchor']] as $g => [$label, $img]): ?>
            <?php $r = $elo[$g]; $rk = ratingRank($r['rating']); ?>
            <div class="row-card">
                <div style="width:56px;flex-shrink:0"><?= art($img, '') ?></div>
                <div class="row-main">
                    <div class="row-title"><?= e($label) ?></div>
                    <div class="row-sub"><?= e($rk['label']) ?> · <?= $r['wins'] ?>V <?= $r['draws'] ?>N <?= $r['losses'] ?>D · record <?= $r['peak'] ?></div>
                </div>
                <div class="val" style="font-family:var(--font-title);font-weight:900;font-size:1.5rem;color:var(--red)"><?= $r['rating'] ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <h2>Livre de bord</h2>
        <?php if ($totalGames === 0): ?>
            <div class="empty-state">
                <div style="width:90px;margin:0 auto 1rem"><?= art('compass', '') ?></div>
                <p class="hand">aucune traversée pour l'instant…</p>
                <?php if ($isMe): ?><a href="/?page=home" class="btn btn-primary mt-1">Choisir un jeu</a><?php endif; ?>
            </div>
        <?php else: ?>
            <div class="game-stats-grid">
                <?php foreach ($games as $slug => $game): ?>
                    <?php if (empty($stats[$slug]['played'])) continue; $s = $stats[$slug]; ?>
                    <div class="game-stat-card">
                        <h3><span style="width:34px;display:inline-block"><?= art($game['art'], '') ?></span><?= e($game['name']) ?></h3>
                        <div class="stat-line"><span>Parties</span><strong><?= $s['played'] ?></strong></div>
                        <div class="stat-line"><span>Victoires</span><strong><?= $s['won'] ?> (<?= $s['win_rate'] ?>%)</strong></div>
                        <?php if ($game['ranking'] === 'best_score'): ?>
                            <div class="stat-line">
                                <span><?= $slug === 'poker' ? 'Plus gros pot' : 'Meilleur score' ?></span>
                                <strong><?= number_format($s['best_score'], 0, ',', ' ') ?><?= $slug === 'poker' ? ' $' : '' ?></strong>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($recent): ?>
        <div class="card">
            <h2>Dernières traversées</h2>
            <div class="stack">
                <?php foreach ($recent as $r): ?>
                    <?php $g = $games[$r['game_type']] ?? ['art' => 'compass', 'name' => $r['game_type']]; ?>
                    <div class="row-card">
                        <div style="width:40px;flex-shrink:0"><?= art($g['art'], '') ?></div>
                        <div class="row-main">
                            <div class="row-title"><?= e($g['name']) ?></div>
                            <div class="row-sub"><?= timeAgo($r['created_at']) ?><?= $r['duration'] ? ' · ' . e(formatDuration((int) $r['duration'])) : '' ?></div>
                        </div>
                        <span class="badge <?= $r['won'] ? 'badge-success' : '' ?>"><?= $r['won'] ? 'Victoire' : 'Défaite' ?></span>
                        <strong style="min-width:70px;text-align:right"><?= number_format((int) $r['score'], 0, ',', ' ') ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isMe): ?>
        <div class="card" id="reglages">
            <h2>Mes informations</h2>
            <div class="form-row" style="align-items:start;gap:2rem">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="email">
                    <h3 class="mb-1">Adresse email</h3>
                    <div class="form-group">
                        <label for="email">Email <span class="optional">(optionnel)</span></label>
                        <input type="email" id="email" name="email" value="<?= e($user['email'] ?? '') ?>" placeholder="toi@exemple.fr">
                    </div>
                    <button class="btn btn-sea">Enregistrer</button>
                </form>
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="password">
                    <h3 class="mb-1">Changer de mot de passe</h3>
                    <div class="form-group"><label for="cur">Actuel</label><input type="password" id="cur" name="current" autocomplete="current-password" required></div>
                    <div class="form-group"><label for="new">Nouveau</label><input type="password" id="new" name="new" minlength="8" autocomplete="new-password" required></div>
                    <div class="form-group"><label for="conf">Confirmation</label><input type="password" id="conf" name="confirm" minlength="8" autocomplete="new-password" required></div>
                    <button class="btn btn-primary">Changer</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('click', async (e) => {
    const add = e.target.closest('[data-add-friend]');
    if (add) {
        add.disabled = true;
        const res = await GH.post('/api/friends.php?action=request', { username: add.dataset.addFriend });
        GH.toast(res.success ? res.message : res.error, { art: res.success ? 'wax-seal' : 'bottle' });
        if (res.success) add.outerHTML = '<span class="badge badge-gold">Demande envoyée</span>';
        else add.disabled = false;
    }
    const inv = e.target.closest('[data-invite]');
    if (inv) {
        inv.disabled = true;
        const res = await GH.post('/api/friends.php?action=invite', { user_id: +inv.dataset.user, game: inv.dataset.invite });
        if (res.success) location.href = res.redirect;
        else { GH.toast(res.error, { art: 'bottle' }); inv.disabled = false; }
    }
});
</script>
