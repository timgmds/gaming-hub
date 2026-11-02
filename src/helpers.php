<?php
/**
 * Fonctions utilitaires : échappement, redirections, CSRF, flash, vues, dates.
 */

/** Échappe une valeur pour l'afficher dans du HTML */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** URL d'un fichier de public/ avec cache-busting basé sur sa date de modification */
function asset(string $path): string
{
    $path = '/' . ltrim($path, '/');
    $file = PUBLIC_PATH . $path;
    return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
}

/** Affiche une vue de views/ avec des variables */
function view(string $name, array $vars = []): void
{
    extract($vars, EXTR_SKIP);
    require VIEW_PATH . '/' . $name . '.php';
}

// ------------------------------------------------------------
// CSRF
// ------------------------------------------------------------

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrf(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals(csrfToken(), $token);
}

// ------------------------------------------------------------
// Messages flash (affichés une seule fois, après une redirection)
// ------------------------------------------------------------

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

// ------------------------------------------------------------
// Validation
// ------------------------------------------------------------

function isValidUsername(string $username): bool
{
    return (bool) preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username);
}

function isValidEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// ------------------------------------------------------------
// Dates
// ------------------------------------------------------------

function timeAgo(?string $timestamp): string
{
    if (!$timestamp) {
        return 'Jamais';
    }
    $seconds = max(0, time() - strtotime($timestamp));

    if ($seconds < 60) return "À l'instant";
    $minutes = intdiv($seconds, 60);
    if ($minutes < 60) return "Il y a $minutes min";
    $hours = intdiv($seconds, 3600);
    if ($hours < 24) return "Il y a $hours h";
    $days = intdiv($seconds, 86400);
    if ($days < 7) return "Il y a $days jour" . ($days > 1 ? 's' : '');
    if ($days < 30) {
        $weeks = intdiv($days, 7);
        return "Il y a $weeks semaine" . ($weeks > 1 ? 's' : '');
    }
    if ($days < 365) return 'Il y a ' . intdiv($days, 30) . ' mois';
    $years = intdiv($days, 365);
    return "Il y a $years an" . ($years > 1 ? 's' : '');
}

function formatDuration(int $seconds): string
{
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    return $h > 0 ? "{$h}h {$m}min" : "{$m} min";
}

/** Couleur stable dérivée d'un texte (avatars) */
function colorFromString(string $text): string
{
    $colors = ['#e53e3e', '#d69e2e', '#38a169', '#3182ce', '#805ad5', '#d53f8c', '#319795', '#dd6b20'];
    return $colors[crc32($text) % count($colors)];
}

// ------------------------------------------------------------
// Éléments graphiques (DA pirate)
// ------------------------------------------------------------

/** Icône du sprite views/layout/icons.php */
function icon(string $name, string $class = ''): string
{
    return '<svg class="icon ' . e($class) . '" aria-hidden="true"><use href="#i-' . e($name) . '"/></svg>';
}

/** Illustration détourée de public/assets/img/art/ */
function art(string $name, string $alt = '', string $class = ''): string
{
    return '<img src="' . e(asset('assets/img/art/' . $name . '.webp')) . '" alt="' . e($alt) . '"'
        . ($class !== '' ? ' class="' . e($class) . '"' : '') . ' loading="lazy" decoding="async">';
}

/** Couleur de cire stable pour un pseudo */
function sealColor(string $username): string
{
    $colors = ['', 'seal-gold', 'seal-sea', 'seal-ink', 'seal-green'];
    return $colors[crc32(strtolower($username)) % count($colors)];
}

/** Initiales d'un pseudo : « ethan_serville » → « ES », « Max » → « M » */
function initials(string $username): string
{
    $parts = preg_split('/[_\s.-]+/', trim($username), -1, PREG_SPLIT_NO_EMPTY) ?: [$username];
    $letters = mb_substr($parts[0], 0, 1);
    if (count($parts) > 1) {
        $letters .= mb_substr($parts[1], 0, 1);
    }
    return mb_strtoupper($letters);
}

/** Avatar en sceau de cire (initiales ou image) */
function avatar(string $username, string $size = '', ?string $imageUrl = null): string
{
    $class = trim('seal ' . sealColor($username) . ($size !== '' ? ' seal-' . $size : ''));
    $inner = $imageUrl ? '<img src="' . e($imageUrl) . '" alt="">' : e(initials($username));
    return '<span class="' . $class . '" title="' . e($username) . '">' . $inner . '</span>';
}
