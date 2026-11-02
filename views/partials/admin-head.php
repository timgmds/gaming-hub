<?php
/** En-tête commun aux pages de la Capitainerie : $title, $hand, $current */
$links = [
    'admin'        => ['Tableau de bord', 'compass'],
    'admin-manage' => ['Modération', 'shield'],
    'admin-stats'  => ['Statistiques', 'chart'],
    'admin-tests'  => ['Diagnostic', 'gear'],
];
?>
<div class="page-head">
    <div>
        <p class="eyebrow">Capitainerie</p>
        <h1 class="title-underline"><?= e($title) ?></h1>
        <?php if (!empty($hand)): ?><p class="hand"><?= e($hand) ?></p><?php endif; ?>
    </div>
    <div style="width:90px"><?= art('lantern', '') ?></div>
</div>
<nav class="pills lb-tabs admin-nav">
    <?php foreach ($links as $page => [$label, $ico]): ?>
        <a href="/?page=<?= $page ?>" class="pill <?= $current === $page ? 'active' : '' ?>"><?= icon($ico) ?><?= $label ?></a>
    <?php endforeach; ?>
</nav>
