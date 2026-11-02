<?php
/**
 * En-tête commun des pages de jeu.
 * @var string      $slug     clé de gameRules()
 * @var string      $title
 * @var string      $hand     sous-titre manuscrit
 * @var string      $art      illustration (public/assets/img/art/)
 * @var string      $actions  boutons HTML supplémentaires
 * @var string|null $back     lien de retour
 * @var array|null  $daily    configuration du défi du jour
 */
$back ??= '/?page=home';
$actions ??= '';
$daily ??= null;
?>
<div class="game-header">
    <div class="page-head-left">
        <a href="<?= e($back) ?>" class="back-btn" aria-label="Retour"><?= icon('back') ?></a>
        <div class="game-head-art"><?= art($art, '') ?></div>
        <div>
            <h1><?= e($title) ?></h1>
            <span class="hand"><?= e($hand) ?></span>
        </div>
    </div>
    <div class="header-actions">
        <?= $actions ?>
        <button type="button" class="btn btn-icon" data-rules title="Règles du jeu" aria-label="Règles du jeu"><?= icon('help') ?></button>
    </div>
</div>

<?php if ($daily): ?>
    <div class="daily-banner">
        <?= art('compass', '') ?>
        <div>
            <strong>Défi du jour n°<?= (int) $daily['number'] ?></strong>
            <?php if ($daily['done'] && !empty($daily['server'])): ?>
                <span>Déjà relevé aujourd'hui : voici ta partie. <a href="/?page=daily">Voir le classement</a></span>
            <?php elseif ($daily['done']): ?>
                <span>Déjà relevé aujourd'hui : cette partie ne comptera pas. <a href="/?page=daily">Voir le classement</a></span>
            <?php else: ?>
                <span>Même grille pour tout le monde, un seul essai. Bonne chance !</span>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<template id="rules-tpl"><?= gameRules($slug) ?></template>
