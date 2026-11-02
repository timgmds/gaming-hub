<?php
$token = (string) ($_GET['token'] ?? '');
$user = findPasswordReset($token);
$error = flash('reset_error');
?>
<div class="auth-page">
    <section class="auth-visual sea">
        <div class="ribbon-wrap"><span class="ribbon"><?= e(SITE_NAME) ?></span></div>
        <?= art('key', 'Une clé ancienne', 'auth-art') ?>
        <p class="hand">Une nouvelle clé pour ton coffre, forgée par la capitainerie.</p>
    </section>

    <section class="auth-panel">
        <div class="auth-card">
            <p class="eyebrow">Clé perdue</p>
            <h1 class="title-underline">Nouveau mot de passe</h1>

            <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

            <?php if (!$user): ?>
                <p class="hand">Ce lien a pris l'eau : il a expiré ou a déjà servi.</p>
                <p class="mt-1">Demande un nouveau lien à un administrateur, il est valable une heure.</p>
                <a href="/?page=login" class="btn btn-primary btn-block mt-2">Retour au port</a>
            <?php else: ?>
                <p class="hand">Ahoy <?= e($user['username']) ?>, choisis ta nouvelle clé.</p>
                <form method="POST" action="/?page=reset">
                    <?= csrfField() ?>
                    <input type="hidden" name="token" value="<?= e($token) ?>">
                    <div class="form-group">
                        <label for="np">Nouveau mot de passe</label>
                        <input type="password" id="np" name="password" minlength="8" autocomplete="new-password" required autofocus>
                    </div>
                    <div class="form-group">
                        <label for="npc">Confirmation</label>
                        <input type="password" id="npc" name="confirm_password" minlength="8" autocomplete="new-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block btn-large">Changer et embarquer</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
