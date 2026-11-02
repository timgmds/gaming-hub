<?php
/**
 * Socle commun des endpoints JSON (public/api/*.php).
 *
 *   require dirname(__DIR__, 2) . '/src/api.php';
 *   apiBoot();                 // JSON + connexion obligatoire
 *   $in = apiInput();          // corps JSON décodé
 *   apiRequirePost();          // POST + jeton CSRF
 *   apiOk(['foo' => 1]);
 */

require __DIR__ . '/bootstrap.php';

class ApiException extends RuntimeException
{
}

function apiBoot(bool $requireAuth = true): void
{
    // Toute sortie parasite (warning PHP…) casserait le JSON : on la capture
    ini_set('display_errors', '0');
    ob_start();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    set_exception_handler(function (Throwable $e) {
        if ($e instanceof ApiException) {
            apiError($e->getMessage(), $e->getCode() ?: 400);
        }
        error_log('[API] ' . $e);
        apiError(APP_DEBUG ? $e->getMessage() : 'Erreur serveur', 500);
    });

    if ($requireAuth && !isLoggedIn()) {
        apiError('Non connecté. Veuillez vous reconnecter.', 401);
    }
    touchActivity();
}

/**
 * Libère le verrou de session dès qu'on n'écrit plus dans $_SESSION :
 * les requêtes de polling d'un même joueur ne se bloquent plus entre elles.
 */
function apiReleaseSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

function apiOk(array $data = []): void
{
    apiSend(['success' => true] + $data, 200);
}

function apiError(string $message, int $status = 400): void
{
    apiSend(['success' => false, 'error' => $message], $status);
}

function apiSend(array $payload, int $status): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Corps de la requête (JSON ou formulaire classique) */
function apiInput(): array
{
    static $input = null;
    if ($input === null) {
        $raw = file_get_contents('php://input');
        $json = $raw ? json_decode($raw, true) : null;
        $input = is_array($json) ? $json + $_POST : $_POST;
    }
    return $input;
}

/** Exige un POST avec un jeton CSRF valide (en-tête X-CSRF-Token ou champ _csrf) */
function apiRequirePost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        apiError('Méthode non autorisée', 405);
    }
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? (apiInput()['_csrf'] ?? null);
    if (!verifyCsrf($token)) {
        apiError('Jeton de sécurité invalide. Rechargez la page.', 419);
    }
}

function apiFail(string $message, int $status = 400): void
{
    throw new ApiException($message, $status);
}
