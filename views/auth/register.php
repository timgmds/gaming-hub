<?php
$error = flash('register_error');
$oldUsername = flash('old_username') ?? '';
$oldEmail = flash('old_email') ?? '';
?>
<div class="auth-page">
    <section class="auth-visual sea">
        <div class="ribbon-wrap"><span class="ribbon"><?= e(SITE_NAME) ?></span></div>
        <?= art('chest-closed', 'Un coffre au trésor cadenassé', 'auth-art') ?>
        <p class="hand">Le coffre est fermé… mais tu n'es qu'à trente secondes de la clé.</p>
        <div class="auth-steps">
            <div><?= art('key', '') ?>Crée ton compte</div>
            <div><?= art('token-crown', '') ?>Grimpe au classement</div>
            <div><?= art('chest-open', '') ?>Ouvre le trésor</div>
        </div>
    </section>

    <section class="auth-panel">
        <div class="auth-card">
            <p class="eyebrow">Nouvelle recrue</p>
            <h1 class="title-underline">Rejoins l'équipage</h1>
            <p class="hand">trente secondes, et tu peux partir !</p>

            <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

            <form method="POST" action="/?page=register">
                <?= csrfField() ?>
                <div class="form-group">
                    <label for="reg_username">Pseudo <span class="required">*</span></label>
                    <input type="text" id="reg_username" name="username" placeholder="3 à 20 caractères"
                           value="<?= e($oldUsername) ?>" pattern="[a-zA-Z0-9_]{3,20}"
                           title="Lettres, chiffres et _ uniquement (3 à 20 caractères)"
                           autocomplete="username" required autofocus>
                    <span class="field-hint">Lettres, chiffres et « _ ». Il sera gravé sur ton sceau.</span>
                </div>
                <div class="form-group">
                    <label for="reg_email">Email <span class="optional">(optionnel)</span></label>
                    <input type="email" id="reg_email" name="email" placeholder="toi@exemple.fr"
                           value="<?= e($oldEmail) ?>" autocomplete="email">
                </div>
                <div class="form-group">
                    <label for="reg_password">Mot de passe <span class="required">*</span></label>
                    <input type="password" id="reg_password" name="password" placeholder="Huit caractères au moins"
                           minlength="8" autocomplete="new-password" required>
                    <div class="segments" id="pw-meter" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                </div>
                <div class="form-group">
                    <label for="reg_confirm">Confirme le mot de passe <span class="required">*</span></label>
                    <input type="password" id="reg_confirm" name="confirm_password" placeholder="••••••••"
                           minlength="8" autocomplete="new-password" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-large">Créer mon compte</button>
            </form>

            <div class="auth-footer">
                <p>Déjà inscrit ? <a href="/?page=login">Connecte-toi</a></p>
            </div>
        </div>
    </section>
</div>

<script>
// Jauge de solidité du mot de passe (4 segments, comme sur la DA)
document.getElementById('reg_password').addEventListener('input', function () {
    const v = this.value;
    let score = 0;
    if (v.length >= 8) score++;
    if (v.length >= 12) score++;
    if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score++;
    if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) score++;
    if (v.length < 8) score = Math.min(score, 1);
    const cls = score >= 4 ? 'ok' : score >= 2 ? 'mid' : '';
    document.querySelectorAll('#pw-meter span').forEach((s, i) => {
        s.className = i < score ? 'on ' + cls : '';
    });
});
</script>
