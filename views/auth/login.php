<?php
$error = flash('login_error');
$success = flash('login_success');
$oldUsername = flash('old_username') ?? '';
// Démo en ligne : le compte d'essai est déjà rempli, il suffit de valider.
$demoUser = getenv('DEMO_USER') ?: '';
$demoPassword = getenv('DEMO_PASSWORD') ?: '';
?>
<div class="auth-page">
    <section class="auth-visual sea">
        <div class="ribbon-wrap"><span class="ribbon"><?= e(SITE_NAME) ?></span></div>
        <?= art('ship', 'Un voilier sur les vagues', 'auth-art') ?>
        <p class="hand">Des énigmes semées en mer, des duels au large et un tripot qui ne ferme jamais.</p>
        <div class="auth-steps">
            <div><?= art('compass', '', 'seal-art') ?>Choisis un jeu</div>
            <div><?= art('token-tower', '') ?>Défie l'équipage</div>
            <div><?= art('wax-seal', '') ?>Gagne des sceaux</div>
        </div>
    </section>

    <section class="auth-panel">
        <div class="auth-card">
            <p class="eyebrow">Retour à bord</p>
            <h1 class="title-underline">Content de te revoir !</h1>
            <p class="hand">ton navire t'attend là où tu l'as laissé…</p>

            <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

            <?php if ($demoUser): ?><div class="alert alert-success">Démo : le compte « <?= e($demoUser) ?> » est déjà rempli (mot de passe : <?= e($demoPassword) ?>). Il suffit de valider.</div><?php endif; ?>

            <form method="POST" action="/?page=login">
                <?= csrfField() ?>
                <div class="form-group">
                    <label for="login_username">Pseudo</label>
                    <input type="text" id="login_username" name="username" placeholder="ton nom de pirate"
                           value="<?= e($oldUsername ?: $demoUser) ?>" autocomplete="username" required <?= $oldUsername ? '' : 'autofocus' ?>>
                </div>
                <div class="form-group">
                    <label for="login_password">Mot de passe</label>
                    <input type="password" id="login_password" name="password" placeholder="••••••••"
                           value="<?= $oldUsername ? '' : e($demoPassword) ?>"
                           autocomplete="current-password" required <?= $oldUsername ? 'autofocus' : '' ?>>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-large">Embarquer !</button>
            </form>

            <div class="auth-footer">
                <p>Pas encore de compte ? <a href="/?page=register">Rejoins l'équipage</a></p>
                <p class="muted" style="font-size:.8rem;margin-top:.4rem">Mot de passe oublié ? Demande un lien à un capitaine (admin).</p>
            </div>
        </div>
    </section>
</div>
