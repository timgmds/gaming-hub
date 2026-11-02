<?php
/**
 * Outils d'administration : journal des actions.
 */

/** Trace une action d'admin (bannissement, suppression, reset…) */
function adminLog(string $action, ?int $targetUserId = null, string $details = ''): void
{
    getDB()->execute(
        'INSERT INTO admin_log (admin_id, action, target_user_id, details) VALUES (?, ?, ?, ?)',
        [getUserId(), $action, $targetUserId, mb_substr($details, 0, 255)]
    );
}

/** Dernières entrées du journal */
function adminLogEntries(int $limit = 100): array
{
    return getDB()->fetchAll(
        'SELECT l.*, a.username AS admin_name, t.username AS target_name
         FROM admin_log l
         LEFT JOIN users a ON a.id = l.admin_id
         LEFT JOIN users t ON t.id = l.target_user_id
         ORDER BY l.id DESC LIMIT ' . max(1, $limit)
    );
}

/** Libellés lisibles des actions du journal */
function adminActionLabel(string $action): string
{
    return [
        'ban'           => 'Bannissement',
        'unban'         => 'Levée de bannissement',
        'delete_user'   => 'Suppression de compte',
        'toggle_admin'  => 'Changement de rôle',
        'reset_link'    => 'Lien de réinitialisation',
        'delete_message'=> 'Message supprimé',
        'reset_score'   => 'Score remis à zéro',
    ][$action] ?? $action;
}
