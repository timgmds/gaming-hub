<?php
/**
 * Session, authentification et inscription.
 */

function startSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name('GAMINGHUB');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Déconnexion après une période d'INACTIVITÉ (et non plus 1h après la connexion,
    // ce qui éjectait les joueurs en pleine partie)
    if (isLoggedIn()) {
        $last = $_SESSION['last_activity'] ?? time();
        if (time() - $last > SESSION_LIFETIME) {
            logoutUser();
            session_start();
            session_regenerate_id(true);
            flash('login_error', 'Session expirée, reconnectez-vous.');
            return;
        }
        $_SESSION['last_activity'] = time();

        // Compte suspendu ou supprimé depuis la connexion : session fermée avant le routeur et l'API
        // (sinon un banni garde la main tant qu'un onglet ouvert interroge le serveur)
        try {
            currentUser();
        } catch (Throwable $e) {
            // Base indisponible : les pages et l'API affichent leur propre erreur juste après
        }
    }
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

function getUserId(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function getUsername(): ?string
{
    return $_SESSION['username'] ?? null;
}

/**
 * Utilisateur connecté, relu en base une fois par requête.
 * (Un admin rétrogradé ou un compte supprimé est pris en compte immédiatement.)
 */
function currentUser(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    if (!isLoggedIn()) {
        return $user = null;
    }

    $user = getDB()->fetch(
        'SELECT id, username, email, avatar_url, preferences, is_admin, banned_until, created_at, last_login
         FROM users WHERE id = ?',
        [getUserId()]
    );

    // Compte supprimé ou suspendu entre-temps : déconnexion immédiate
    if (!$user || ($user['banned_until'] !== null && strtotime($user['banned_until']) > time())) {
        $reason = $user ? banMessage($user['banned_until']) : "Ce compte n'existe plus.";
        logoutUser();
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            session_start();
            session_regenerate_id(true);
            flash('login_error', $reason);
        }
        return $user = null;
    }
    return $user;
}

function banMessage(string $bannedUntil): string
{
    return "Ce compte est suspendu jusqu'au " . date('d/m/Y à H:i', strtotime($bannedUntil)) . '.';
}

function isAdmin(): bool
{
    $user = currentUser();
    return $user !== null && (bool) $user['is_admin'];
}

/** Marque l'utilisateur comme "en ligne" (au plus une écriture par minute) */
function touchActivity(): void
{
    if (!isLoggedIn()) {
        return;
    }
    if (time() - ($_SESSION['activity_ping'] ?? 0) < 60) {
        return;
    }
    $_SESSION['activity_ping'] = time();
    getDB()->execute(
        'INSERT INTO user_activity (user_id, last_seen) VALUES (?, NOW())
         ON DUPLICATE KEY UPDATE last_seen = NOW()',
        [getUserId()]
    );
}

function loginUser(int $userId, string $username): void
{
    session_regenerate_id(true); // protection contre la fixation de session
    $_SESSION['user_id'] = $userId;
    $_SESSION['username'] = $username;
    $_SESSION['last_activity'] = time();
    unset($_SESSION['activity_ping']);

    getDB()->execute('UPDATE users SET last_login = NOW() WHERE id = ?', [$userId]);
}

function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ------------------------------------------------------------
// Anti-bruteforce, sur une fenêtre de 15 minutes :
//  - 5 essais ratés sur un compte depuis une IP : ce compte est bloqué pour cette IP ;
//  - 20 essais ratés depuis une IP, tous comptes confondus : cette IP est bloquée ;
//  - 50 essais ratés sur un compte, toutes IP confondues : bloqué pour les IP qui ont déjà raté sur ce compte.
// Un tiers ne peut donc pas empêcher le propriétaire de se connecter depuis sa propre IP.
// ------------------------------------------------------------

const LOGIN_WINDOW = 900;
const LOGIN_MAX_PER_USER_IP = 5;
const LOGIN_MAX_PER_IP = 20;
const LOGIN_MAX_PER_USER = 50;

function clientIp(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Secondes de blocage restantes (0 = connexion autorisée) */
function loginLockRemaining(string $username): int
{
    $db = getDB();
    $user = strtolower(substr($username, 0, 50)); // même forme que recordLoginFailure()
    $ip = clientIp();

    // [nombre d'échecs, horodatage du plus ancien] dans la fenêtre
    $failures = function (string $where, array $params) use ($db): array {
        $row = $db->fetch(
            "SELECT COUNT(*) AS n, UNIX_TIMESTAMP(MIN(attempted_at)) AS first FROM login_attempts
             WHERE $where AND attempted_at > NOW() - INTERVAL " . LOGIN_WINDOW . ' SECOND',
            $params
        );
        return [(int) ($row['n'] ?? 0), (int) ($row['first'] ?? 0)];
    };

    [$pairCount, $pairFirst] = $failures('username = ? AND ip = ?', [$user, $ip]);
    [$ipCount, $ipFirst] = $failures('ip = ?', [$ip]);

    $locks = [];
    if ($pairCount >= LOGIN_MAX_PER_USER_IP) {
        $locks[] = $pairFirst;
    }
    if ($ipCount >= LOGIN_MAX_PER_IP) {
        $locks[] = $ipFirst;
    }
    if ($pairCount > 0) {
        [$userCount, $userFirst] = $failures('username = ?', [$user]);
        if ($userCount >= LOGIN_MAX_PER_USER) {
            $locks[] = $userFirst;
        }
    }

    $remaining = 0;
    foreach ($locks as $first) {
        $remaining = max($remaining, $first + LOGIN_WINDOW - time());
    }
    return max(0, $remaining);
}

function recordLoginFailure(string $username): void
{
    $db = getDB();
    $db->execute('INSERT INTO login_attempts (ip, username) VALUES (?, ?)', [clientIp(), strtolower(substr($username, 0, 50))]);
    if (random_int(1, 50) === 1) {
        $db->execute('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
    }
}

function authenticateUser(string $username, string $password): array
{
    $wait = loginLockRemaining($username);
    if ($wait > 0) {
        return ['success' => false, 'error' => 'Trop de tentatives. Réessaie dans ' . max(1, (int) ceil($wait / 60)) . ' min.'];
    }

    $user = getDB()->fetch('SELECT id, username, password, banned_until FROM users WHERE username = ?', [$username]);

    // Message volontairement générique
    if (!$user || !password_verify($password, $user['password'])) {
        recordLoginFailure($username);
        return ['success' => false, 'error' => 'Pseudo ou mot de passe incorrect.'];
    }

    getDB()->execute('DELETE FROM login_attempts WHERE username = ?', [strtolower($username)]);

    if ($user['banned_until'] !== null && strtotime($user['banned_until']) > time()) {
        return ['success' => false, 'error' => banMessage($user['banned_until'])];
    }

    // Met à niveau le hash si l'algorithme par défaut de PHP a évolué
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        getDB()->execute('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    loginUser((int) $user['id'], $user['username']);
    return ['success' => true];
}

function createUser(string $username, string $password, ?string $email = null): array
{
    $db = getDB();

    if ($db->fetch('SELECT id FROM users WHERE username = ?', [$username])) {
        return ['success' => false, 'error' => "Ce nom d'utilisateur est déjà pris"];
    }
    if ($email && $db->fetch('SELECT id FROM users WHERE email = ?', [$email])) {
        return ['success' => false, 'error' => 'Cet email est déjà utilisé'];
    }

    $userId = $db->insert(
        'INSERT INTO users (username, password, email) VALUES (?, ?, ?)',
        [$username, password_hash($password, PASSWORD_DEFAULT), $email ?: null]
    );

    return ['success' => true, 'user_id' => $userId];
}

// ------------------------------------------------------------
// Traitement des formulaires (appelés par le routeur en POST)
// ------------------------------------------------------------

function handleLogin(): void
{
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        flash('login_error', 'Formulaire expiré, réessayez.');
        redirect('/?page=login');
    }

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        flash('login_error', 'Veuillez remplir tous les champs');
        redirect('/?page=login');
    }

    $result = authenticateUser($username, $password);
    if (!$result['success']) {
        flash('login_error', $result['error']);
        flash('old_username', $username);
        redirect('/?page=login');
    }
    redirect('/?page=home');
}

function handleRegister(): void
{
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        flash('register_error', 'Formulaire expiré, réessayez.');
        redirect('/?page=register');
    }

    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    $error = null;
    if ($username === '' || $password === '' || $confirm === '') {
        $error = 'Veuillez remplir tous les champs obligatoires';
    } elseif (!isValidUsername($username)) {
        $error = "Le nom d'utilisateur doit faire 3 à 20 caractères (lettres, chiffres, _)";
    } elseif ($email !== '' && !isValidEmail($email)) {
        $error = 'Adresse email invalide';
    } elseif (strlen($password) < 8) {
        $error = 'Le mot de passe doit contenir au moins 8 caractères';
    } elseif ($password !== $confirm) {
        $error = 'Les mots de passe ne correspondent pas';
    }

    if ($error === null) {
        $result = createUser($username, $password, $email ?: null);
        if ($result['success']) {
            loginUser($result['user_id'], $username);
            redirect('/?page=home');
        }
        $error = $result['error'];
    }

    flash('register_error', $error);
    flash('old_username', $username);
    flash('old_email', $email);
    redirect('/?page=register');
}

// ------------------------------------------------------------
// Mot de passe : changement (profil) et réinitialisation (lien admin)
// ------------------------------------------------------------

function changePassword(int $userId, string $current, string $new, string $confirm): ?string
{
    $hash = getDB()->value('SELECT password FROM users WHERE id = ?', [$userId]);
    if (!$hash || !password_verify($current, $hash)) {
        return 'Mot de passe actuel incorrect.';
    }
    if (strlen($new) < 8) {
        return 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
    }
    if ($new !== $confirm) {
        return 'Les deux mots de passe ne correspondent pas.';
    }
    getDB()->execute('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $userId]);
    return null;
}

/** Crée un lien de réinitialisation valable 1 h ; seul le hash du jeton est stocké */
function createPasswordReset(int $userId, ?int $adminId): string
{
    $token = bin2hex(random_bytes(24));
    $db = getDB();
    $db->execute('DELETE FROM password_resets WHERE user_id = ? OR expires_at < NOW()', [$userId]);
    $db->execute(
        'INSERT INTO password_resets (token_hash, user_id, expires_at, created_by) VALUES (?, ?, NOW() + INTERVAL 1 HOUR, ?)',
        [hash('sha256', $token), $userId, $adminId]
    );
    return $token;
}

/** Utilisateur correspondant à un jeton encore valide */
function findPasswordReset(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
        return null;
    }
    return getDB()->fetch(
        'SELECT u.id, u.username FROM password_resets r JOIN users u ON u.id = r.user_id
         WHERE r.token_hash = ? AND r.expires_at > NOW()',
        [hash('sha256', $token)]
    );
}

function handlePasswordReset(): void
{
    $token = (string) ($_POST['token'] ?? '');
    $back = '/?page=reset&token=' . urlencode($token);
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        flash('reset_error', 'Formulaire expiré, réessaie.');
        redirect($back);
    }
    $user = findPasswordReset($token);
    if (!$user) {
        flash('reset_error', 'Ce lien a expiré ou a déjà servi.');
        redirect($back);
    }
    $password = (string) ($_POST['password'] ?? '');
    if (strlen($password) < 8 || $password !== ($_POST['confirm_password'] ?? '')) {
        flash('reset_error', '8 caractères minimum, et les deux mots de passe doivent être identiques.');
        redirect($back);
    }
    $db = getDB();
    $db->execute('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    $db->execute('DELETE FROM password_resets WHERE user_id = ?', [$user['id']]);
    $db->execute('DELETE FROM login_attempts WHERE username = ?', [strtolower($user['username'])]);
    flash('login_success', 'Mot de passe changé, tu peux embarquer !');
    flash('old_username', $user['username']);
    redirect('/?page=login');
}
