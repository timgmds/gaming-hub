<div class="sea error-sea">
    <div class="error-page">
        <div class="error-art"><?= art('compass', 'Une boussole') ?></div>
        <h1>Tu t'es égaré…</h1>
        <p>cette page n'existe pas, ou elle a pris le large.</p>
        <a href="/?page=<?= isLoggedIn() ? 'home' : 'login' ?>" class="btn btn-gold btn-large">Retour au port</a>
    </div>
</div>
