<?php
/** @var string $page  @var string $title  @var bool $fullWidth  @var bool $bare */
$loggedIn = isLoggedIn();
try {
    $me = $loggedIn ? currentUser() : null;
    $showAdmin = $me && $me['is_admin'];
} catch (Throwable $e) {
    $me = null; // BDD indisponible : on affiche quand même la page d'erreur
    $showAdmin = false;
}

$nav = [
    'home'        => ['Jeux', 'compass'],
    'daily'       => ['Défi du jour', 'hourglass'],
    'leaderboard' => ['Classement', 'crown'],
    'chat'        => ['Taverne', 'tankard'],
    'crew'        => ['Équipage', 'crew'],
];
if ($showAdmin) {
    $nav['admin'] = ['Capitainerie', 'helm'];
}
$tabs = ['home' => ['Jeux', 'compass'], 'daily' => ['Défi', 'hourglass'], 'leaderboard' => ['Classement', 'crown'], 'chat' => ['Taverne', 'tankard'], 'profile' => ['Profil', 'user']];

// Rubrique active : les pages de jeu restent sous « Jeux »
$section = $page;
if (strpos($page, 'admin') === 0) {
    $section = 'admin';
} elseif (!isset($nav[$page]) && $page !== 'profile') {
    $section = 'home';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="Gaming Hub : le port des joueurs. Énigmes, duels, poker et défis du jour, sous pavillon pirate.">
    <meta name="theme-color" content="#2c535d">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title><?= e($title) ?> — <?= e(SITE_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= asset('assets/img/icon-192.png') ?>">
    <link rel="apple-touch-icon" href="<?= asset('assets/img/icon-192.png') ?>">
    <link rel="manifest" href="/manifest.webmanifest">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alegreya:ital,wght@0,700;0,800;0,900;1,700&family=Caveat:wght@500;600&family=Nunito:wght@400;600;700;800;900&family=Rye&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
    <?php if (!empty($daily)): ?>
        <script>window.GH_DAILY = <?= json_encode($daily, JSON_UNESCAPED_UNICODE) ?>;</script>
    <?php endif; ?>
    <script src="<?= asset('assets/js/app.js') ?>"></script>
</head>
<body class="page-<?= e($page) ?>">
<?php view('layout/icons'); ?>

<?php if ($loggedIn && $me && empty($bare)): ?>
    <header class="site-header">
        <div class="sea-edge">
            <div class="sea">
                <nav class="navbar" aria-label="Navigation principale">
                    <span class="logo-wrap"><a href="/?page=home" class="logo"><?= e(SITE_NAME) ?></a></span>
                    <ul class="nav-links">
                        <?php foreach ($nav as $slug => [$label, $ico]): ?>
                            <li><a href="/?page=<?= $slug ?>" class="<?= $section === $slug ? 'active' : '' ?>"><?= icon($ico) ?><?= $label ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="nav-tools">
                        <button type="button" class="nav-tool" data-sound-toggle aria-label="Son"></button>
                        <div class="notif-wrap">
                            <button type="button" class="nav-tool" data-notif-bell aria-label="Notifications">
                                <?= icon('bell') ?><span class="count" data-n="0"></span>
                            </button>
                        </div>
                        <a href="/?page=profile" class="nav-profile" title="Mon carnet de bord"><?= avatar($me['username'], 'sm', $me['avatar_url'] ?: null) ?></a>
                    </div>
                </nav>
            </div>
        </div>
    </header>

    <nav class="tabbar" aria-label="Navigation">
        <?php foreach ($tabs as $slug => [$label, $ico]): ?>
            <a href="/?page=<?= $slug ?>" class="<?= ($section === $slug || ($slug === 'profile' && $page === 'profile')) ? 'active' : '' ?>"><?= icon($ico) ?><?= $label ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<main class="main-content" id="contenu">
