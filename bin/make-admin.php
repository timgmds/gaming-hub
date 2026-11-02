<?php
/**
 * Donne (ou retire) les droits administrateur à un compte existant.
 *
 *   docker compose exec app php bin/make-admin.php MonPseudo
 *   docker compose exec app php bin/make-admin.php MonPseudo --remove
 */

if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

$username = $argv[1] ?? null;
$remove = in_array('--remove', $argv, true);

if (!$username) {
    fwrite(STDERR, "Usage : php bin/make-admin.php <pseudo> [--remove]\n");
    exit(1);
}

$db = getDB();
$user = $db->fetch('SELECT id, username, is_admin FROM users WHERE username = ?', [$username]);
if (!$user) {
    fwrite(STDERR, "Aucun utilisateur « $username ». Inscris-toi d'abord sur le site.\n");
    exit(1);
}

$db->execute('UPDATE users SET is_admin = ? WHERE id = ?', [$remove ? 0 : 1, $user['id']]);
echo $remove
    ? "✔ {$user['username']} n'est plus administrateur.\n"
    : "✔ {$user['username']} est maintenant administrateur.\n";
