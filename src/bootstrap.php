<?php
/**
 * Gaming Hub — Initialisation commune (pages + API)
 * Charge la config (.env), la base de données, la session et les helpers.
 */

define('GAMING_HUB', true);
define('ROOT_PATH', dirname(__DIR__));
define('VIEW_PATH', ROOT_PATH . '/views');
define('PUBLIC_PATH', ROOT_PATH . '/public');

require __DIR__ . '/env.php';
loadEnv(ROOT_PATH . '/.env');

define('APP_ENV', env('APP_ENV', 'production'));
define('APP_DEBUG', filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN));
define('SITE_NAME', env('APP_NAME', 'Gaming Hub'));
define('SESSION_LIFETIME', (int) env('SESSION_LIFETIME', '7200'));

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
date_default_timezone_set(env('APP_TIMEZONE', 'Europe/Paris'));

require __DIR__ . '/Database.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/games.php';
require __DIR__ . '/social.php';
require __DIR__ . '/achievements.php';
require __DIR__ . '/daily.php';
require __DIR__ . '/rooms.php';
require __DIR__ . '/duels.php';
require __DIR__ . '/admin.php';

// Pas de session en ligne de commande (scripts bin/)
if (PHP_SAPI !== 'cli') {
    startSession();
}
