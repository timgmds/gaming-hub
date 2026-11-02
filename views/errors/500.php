<?php /** @var Throwable $error */ ?>
<div class="container">
    <div class="error-page">
        <div class="error-art"><?= art('lantern', 'Une lanterne') ?></div>
        <h1>Avarie à bord !</h1>
        <p class="hand">une erreur est survenue, l'équipage écope.</p>
        <?php if (str_contains($error->getMessage(), 'base de données')): ?>
            <p class="muted">La base de données ne répond pas. En local, vérifie que Docker tourne :
                <code>docker compose up -d</code></p>
        <?php endif; ?>
        <a href="/" class="btn btn-primary mt-1">Réessayer</a>

        <?php if (APP_DEBUG): ?>
            <pre class="error-details"><?= e(get_class($error) . ': ' . $error->getMessage() . "\n\n" . $error->getFile() . ':' . $error->getLine() . "\n\n" . $error->getTraceAsString()) ?></pre>
        <?php endif; ?>
    </div>
</div>
