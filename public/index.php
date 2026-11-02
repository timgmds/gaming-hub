<?php
/**
 * Gaming Hub — Routeur principal (front controller)
 * Toutes les pages passent par ici : /?page=xxx
 */

require dirname(__DIR__) . '/src/bootstrap.php';

// slug => vue dans views/, accès (guest|user|admin), titre,
//         full : sans pied de page, bare : sans en-tête ni pied (connexion…)
$routes = [
    // Authentification
    'login'             => ['view' => 'auth/login',              'auth' => 'guest', 'title' => 'Connexion', 'bare' => true],
    'register'          => ['view' => 'auth/register',           'auth' => 'guest', 'title' => 'Inscription', 'bare' => true],
    'reset'             => ['view' => 'auth/reset',              'auth' => 'guest', 'title' => 'Nouveau mot de passe', 'bare' => true],

    // Pages
    'home'              => ['view' => 'pages/home',              'auth' => 'user',  'title' => 'Le port'],
    'daily'             => ['view' => 'pages/daily',             'auth' => 'user',  'title' => 'Défi du jour'],
    'profile'           => ['view' => 'pages/profile',           'auth' => 'user',  'title' => 'Carnet de bord'],
    'leaderboard'       => ['view' => 'pages/leaderboard',       'auth' => 'user',  'title' => 'Classement'],
    'chat'              => ['view' => 'pages/chat',              'auth' => 'user',  'title' => 'La Taverne'],
    'crew'              => ['view' => 'pages/crew',              'auth' => 'user',  'title' => 'Équipage'],

    // Jeux solo / stratégie
    '2048'              => ['view' => 'games/2048',              'auth' => 'user',  'title' => '2048'],
    'wordle'            => ['view' => 'games/wordle',            'auth' => 'user',  'title' => 'Wordle'],
    'sudoku'            => ['view' => 'games/sudoku',            'auth' => 'user',  'title' => 'Sudoku'],
    'demineur'          => ['view' => 'games/demineur',          'auth' => 'user',  'title' => 'Démineur'],
    'bataille'          => ['view' => 'games/bataille',          'auth' => 'user',  'title' => 'Bataille navale'],
    'echecs'            => ['view' => 'games/echecs',            'auth' => 'user',  'title' => 'Échecs'],
    'puissance4'        => ['view' => 'games/puissance4',        'auth' => 'user',  'title' => 'Puissance 4'],

    // Multijoueur
    'puissance4-online' => ['view' => 'games/puissance4-online', 'auth' => 'user',  'title' => 'Puissance 4 en ligne'],
    'echecs-online'     => ['view' => 'games/echecs-online',     'auth' => 'user',  'title' => 'Échecs en ligne'],
    'poker'             => ['view' => 'games/poker-lobby',       'auth' => 'user',  'title' => 'Poker'],
    'poker-room'        => ['view' => 'games/poker-room',        'auth' => 'user',  'title' => 'Table de poker', 'full' => true],

    // Administration
    'admin'             => ['view' => 'admin/dashboard',         'auth' => 'admin', 'title' => 'Capitainerie'],
    'admin-manage'      => ['view' => 'admin/moderation',        'auth' => 'admin', 'title' => 'Modération'],
    'admin-stats'       => ['view' => 'admin/stats',             'auth' => 'admin', 'title' => 'Statistiques'],
    'admin-tests'       => ['view' => 'admin/tests',             'auth' => 'admin', 'title' => 'Diagnostic'],
];

$page = (string) ($_GET['page'] ?? '');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$daily = null;

try {
    if ($page === '') {
        redirect(isLoggedIn() ? '/?page=home' : '/?page=login');
    }

    // Déconnexion (POST + CSRF pour éviter les déconnexions forcées via un lien piégé)
    if ($page === 'logout') {
        if ($isPost && verifyCsrf($_POST['csrf_token'] ?? null)) {
            logoutUser();
        }
        redirect('/?page=login');
    }

    if ($isPost && !isLoggedIn()) {
        match ($page) {
            'login'    => handleLogin(),
            'register' => handleRegister(),
            'reset'    => handlePasswordReset(),
            default    => null,
        };
    }

    $route = $routes[$page] ?? null;
    $status = 200;

    if ($route === null) {
        $route = ['view' => 'errors/404', 'auth' => 'public', 'title' => 'Égaré en mer', 'bare' => true];
        $status = 404;
    } elseif ($route['auth'] === 'guest' && isLoggedIn()) {
        redirect('/?page=home');
    } elseif ($route['auth'] !== 'guest' && !isLoggedIn()) {
        redirect('/?page=login');
    } elseif ($route['auth'] === 'admin' && !isAdmin()) {
        $route = ['view' => 'errors/403', 'auth' => 'user', 'title' => 'Accès refusé'];
        $status = 403;
    }

    if (isLoggedIn()) {
        touchActivity();
        $daily = dailyClientConfig($page);
    }

    // La vue est rendue en mémoire d'abord : elle peut encore rediriger ou changer le titre
    ob_start();
    view($route['view'], ['page' => $page, 'daily' => $daily]);
    $content = ob_get_clean();
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    error_log('[PAGE] ' . $e);
    $status = 500;
    $route = ['title' => 'Avarie', 'full' => false];
    ob_start();
    view('errors/500', ['error' => $e]);
    $content = ob_get_clean();
}

http_response_code($status);
$layout = [
    'page' => $page,
    'title' => $route['title'],
    'fullWidth' => !empty($route['full']),
    'bare' => !empty($route['bare']),
    'daily' => $daily,
];
view('layout/header', $layout);
echo $content;
view('layout/footer', $layout);
