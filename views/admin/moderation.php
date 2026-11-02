<?php
/**
 * Modération : utilisateurs (rôle, bannissement, reset), chat, scores suspects, journal.
 * Pattern POST → redirection → GET (pas de double soumission en rechargeant).
 */
$db = getDB();
$me = getUserId();
$tab = in_array($_GET['tab'] ?? '', ['users', 'chat', 'scores', 'log'], true) ? $_GET['tab'] : 'users';
$banDurations = ['1' => '1 jour', '7' => '7 jours', '30' => '30 jours', '3650' => 'Définitif'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        flash('admin_error', 'Formulaire expiré, réessaie.');
        redirect('/?page=admin-manage&tab=' . $tab);
    }

    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $target = in_array($action, ['delete_user', 'toggle_admin', 'ban', 'unban', 'reset_link'], true)
        ? $db->fetch('SELECT id, username FROM users WHERE id = ?', [$id])
        : null;

    switch ($action) {
        case 'delete_user':
        case 'toggle_admin':
        case 'ban':
            if (!$target || $id === $me) {
                flash('admin_error', 'Action impossible sur ce compte.');
                break;
            }
            if ($action === 'delete_user') {
                adminLog('delete_user', null, $target['username']); // la cible disparaît : on garde le pseudo
                $db->execute('DELETE FROM users WHERE id = ?', [$id]); // cascade : scores, messages…
                flash('admin_success', $target['username'] . ' a été jeté par-dessus bord.');
            } elseif ($action === 'toggle_admin') {
                $db->execute('UPDATE users SET is_admin = 1 - is_admin WHERE id = ?', [$id]);
                adminLog('toggle_admin', $id);
                flash('admin_success', 'Rôle de ' . $target['username'] . ' mis à jour.');
            } else {
                $days = array_key_exists($_POST['days'] ?? '', $banDurations) ? (int) $_POST['days'] : 1;
                $reason = trim((string) ($_POST['reason'] ?? ''));
                $db->execute('UPDATE users SET banned_until = NOW() + INTERVAL ? DAY WHERE id = ?', [$days, $id]);
                adminLog('ban', $id, $banDurations[(string) $days] . ($reason !== '' ? ' — ' . $reason : ''));
                flash('admin_success', $target['username'] . ' est consigné à quai (' . mb_strtolower($banDurations[(string) $days]) . ').');
            }
            break;

        case 'unban':
            if ($target) {
                $db->execute('UPDATE users SET banned_until = NULL WHERE id = ?', [$id]);
                adminLog('unban', $id);
                flash('admin_success', $target['username'] . ' peut remonter à bord.');
            }
            break;

        case 'reset_link':
            if ($target) {
                $token = createPasswordReset($id, $me);
                adminLog('reset_link', $id);
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                flash('admin_link', json_encode([
                    'user' => $target['username'],
                    'url'  => $scheme . '://' . $_SERVER['HTTP_HOST'] . '/?page=reset&token=' . $token,
                ]));
            }
            break;

        case 'delete_message':
            $table = ($_POST['source'] ?? '') === 'poker' ? 'poker_chat' : 'chat_messages';
            $msg = $db->fetch("SELECT user_id, message FROM $table WHERE id = ?", [$id]);
            if ($msg) {
                $db->execute("DELETE FROM $table WHERE id = ?", [$id]);
                adminLog('delete_message', $msg['user_id'] ? (int) $msg['user_id'] : null, mb_substr($msg['message'], 0, 120));
            }
            flash('admin_success', 'Message supprimé.');
            break;

        case 'reset_score':
            $row = $db->fetch('SELECT user_id, game_type, best_score FROM game_stats WHERE id = ?', [$id]);
            if ($row) {
                $db->execute('UPDATE game_stats SET best_score = 0, won = 0 WHERE id = ?', [$id]);
                adminLog('reset_score', (int) $row['user_id'], $row['game_type'] . ' : ' . $row['best_score']);
            }
            flash('admin_success', 'Score réinitialisé.');
            break;
    }
    redirect('/?page=admin-manage&tab=' . $tab);
}

$success = flash('admin_success');
$error = flash('admin_error');
$link = json_decode((string) flash('admin_link'), true);
$games = gameRegistry();

$users = $db->fetchAll('SELECT id, username, email, is_admin, banned_until, created_at, last_login FROM users ORDER BY id DESC');
$bannedCount = count(array_filter($users, fn($u) => $u['banned_until'] && strtotime($u['banned_until']) > time()));

$messages = $db->fetchAll(
    "SELECT m.id, m.message, m.created_at, m.source, u.username FROM (
        (SELECT id, message, created_at, user_id, 'general' AS source FROM chat_messages ORDER BY id DESC LIMIT 50)
        UNION ALL
        (SELECT id, message, created_at, user_id, 'poker' AS source FROM poker_chat ORDER BY id DESC LIMIT 50)
     ) m
     LEFT JOIN users u ON u.id = m.user_id
     ORDER BY m.created_at DESC
     LIMIT 80"
);

$scores = $db->fetchAll(
    'SELECT gs.id, gs.game_type, gs.best_score, gs.won, gs.played, u.username
     FROM game_stats gs JOIN users u ON u.id = gs.user_id
     WHERE gs.best_score > 0 OR gs.won > 0
     ORDER BY gs.best_score DESC LIMIT 50'
);

$log = $tab === 'log' ? adminLogEntries(150) : [];

/** Petit formulaire POST d'une action */
function adminAction(string $action, int $id, string $label, string $class, string $confirm, array $extra = []): string
{
    $html = '<form method="POST" class="inline-form"' . ($confirm !== '' ? ' onsubmit="return confirm(\'' . e(addslashes($confirm)) . '\')"' : '') . '>' . csrfField()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">';
    foreach ($extra as $k => $v) {
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return $html . '<button type="submit" class="btn btn-sm ' . $class . '">' . $label . '</button></form>';
}
?>
<div class="container">
    <?php view('partials/admin-head', ['title' => 'Modération', 'hand' => 'la loi du bord, appliquée avec justice', 'current' => 'admin-manage']) ?>

    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($link): ?>
        <div class="card card-gold">
            <h3 class="mb-1"><?= icon('link') ?> Lien de réinitialisation pour <?= e($link['user']) ?></h3>
            <p class="muted">Valable 1 heure, utilisable une seule fois. Transmets-le en privé : il ne sera plus affiché.</p>
            <div class="code-box mt-1">
                <input class="form-input" value="<?= e($link['url']) ?>" readonly onclick="this.select()" style="flex:1">
                <button type="button" class="btn btn-sm btn-gold" onclick="GH.copy(<?= e(json_encode($link['url'])) ?>)"><?= icon('copy') ?>Copier</button>
            </div>
        </div>
    <?php endif; ?>

    <nav class="pills lb-tabs">
        <a href="/?page=admin-manage&amp;tab=users" class="pill <?= $tab === 'users' ? 'active' : '' ?>"><?= icon('crew') ?>Matelots (<?= count($users) ?>)</a>
        <a href="/?page=admin-manage&amp;tab=chat" class="pill <?= $tab === 'chat' ? 'active' : '' ?>"><?= icon('tankard') ?>Taverne</a>
        <a href="/?page=admin-manage&amp;tab=scores" class="pill <?= $tab === 'scores' ? 'active' : '' ?>"><?= icon('crown') ?>Scores</a>
        <a href="/?page=admin-manage&amp;tab=log" class="pill <?= $tab === 'log' ? 'active' : '' ?>"><?= icon('scroll') ?>Journal de bord</a>
    </nav>

    <?php if ($tab === 'users'): ?>
        <div class="admin-section">
            <h2>Matelots <?php if ($bannedCount): ?><span class="badge badge-danger"><?= $bannedCount ?> consigné<?= $bannedCount > 1 ? 's' : '' ?></span><?php endif; ?></h2>
            <div class="table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Matelot</th><th>Email</th><th>Rôle</th><th>Dernière connexion</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php $banned = $u['banned_until'] && strtotime($u['banned_until']) > time(); ?>
                        <tr>
                            <td>
                                <a href="/?page=profile&amp;user=<?= urlencode($u['username']) ?>" style="display:flex;align-items:center;gap:.5rem">
                                    <?= avatar($u['username'], 'sm') ?><strong><?= e($u['username']) ?></strong>
                                </a>
                                <small class="muted">#<?= (int) $u['id'] ?> · inscrit <?= mb_strtolower(timeAgo($u['created_at'])) ?></small>
                            </td>
                            <td><?= e($u['email'] ?? '—') ?></td>
                            <td>
                                <?= $u['is_admin'] ? '<span class="badge badge-gold">Capitaine</span>' : '<span class="badge">Matelot</span>' ?>
                                <?php if ($banned): ?>
                                    <br><span class="badge badge-danger" title="jusqu'au <?= date('d/m/Y H:i', strtotime($u['banned_until'])) ?>">Consigné<?= strtotime($u['banned_until']) > time() + 365 * 86400 ? ' à vie' : " jusqu'au " . date('d/m', strtotime($u['banned_until'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="muted"><?= timeAgo($u['last_login']) ?></td>
                            <td style="white-space:nowrap">
                                <?php if ((int) $u['id'] !== $me): ?>
                                    <?= adminAction('reset_link', (int) $u['id'], icon('link'), 'btn-icon', '', []) ?>
                                    <?php if ($banned): ?>
                                        <?= adminAction('unban', (int) $u['id'], 'Lever', 'btn-success', 'Lever la sanction de ' . $u['username'] . ' ?') ?>
                                    <?php else: ?>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Consigner <?= e(addslashes($u['username'])) ?> à quai ?')">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="ban">
                                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                            <select name="days" class="form-select" style="padding:.25rem .5rem;font-size:.8rem;width:auto">
                                                <?php foreach ($banDurations as $d => $label): ?><option value="<?= $d ?>"><?= $label ?></option><?php endforeach; ?>
                                            </select>
                                            <input type="text" name="reason" class="form-input" placeholder="Motif" maxlength="100" style="padding:.25rem .5rem;font-size:.8rem;width:110px">
                                            <button class="btn btn-sm btn-dark"><?= icon('lock') ?>Bannir</button>
                                        </form>
                                    <?php endif; ?>
                                    <?= adminAction('toggle_admin', (int) $u['id'], $u['is_admin'] ? 'Rétrograder' : 'Capitaine', 'btn-sea', 'Changer le rôle de ' . $u['username'] . ' ?') ?>
                                    <?= adminAction('delete_user', (int) $u['id'], icon('trash'), 'btn-primary btn-icon', 'Supprimer définitivement ' . $u['username'] . ' et toutes ses données ?') ?>
                                <?php else: ?>
                                    <span class="hand">c'est toi</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="hand mt-1"><?= icon('link') ?> génère un lien de nouveau mot de passe, valable une heure.</p>
        </div>
    <?php elseif ($tab === 'chat'): ?>
        <div class="admin-section">
            <h2>Messages récents</h2>
            <div class="table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Quand</th><th>Auteur</th><th>Message</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($messages as $m): ?>
                        <tr>
                            <td style="white-space:nowrap">
                                <?= timeAgo($m['created_at']) ?><br>
                                <span class="badge <?= $m['source'] === 'poker' ? 'badge-danger' : 'badge-sea' ?>"><?= $m['source'] === 'poker' ? 'Poker' : 'Taverne' ?></span>
                            </td>
                            <td><strong><?= e($m['username'] ?? 'Inconnu') ?></strong></td>
                            <td style="word-break: break-word;"><?= e($m['message']) ?></td>
                            <td><?= adminAction('delete_message', (int) $m['id'], icon('trash'), 'btn-primary btn-icon', 'Supprimer ce message ?', ['source' => $m['source']]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$messages): ?>
                        <tr><td colspan="4" class="text-center muted">Aucun message.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php elseif ($tab === 'scores'): ?>
        <div class="admin-section">
            <h2>Meilleurs scores</h2>
            <p class="hand mb-1">remets à zéro les scores impossibles, la triche se paie au fouet.</p>
            <div class="table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Jeu</th><th>Joueur</th><th>Meilleur score</th><th>Victoires</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($scores as $s): ?>
                        <tr>
                            <td><?= e($games[$s['game_type']]['name'] ?? $s['game_type']) ?></td>
                            <td><?= e($s['username']) ?></td>
                            <td style="font-weight:900;color:var(--red)"><?= number_format((int) $s['best_score'], 0, ',', ' ') ?></td>
                            <td><?= (int) $s['won'] ?> / <?= (int) $s['played'] ?></td>
                            <td><?= adminAction('reset_score', (int) $s['id'], 'Reset', 'btn-gold', 'Remettre ce score à zéro ?') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="admin-section">
            <h2>Journal de bord</h2>
            <p class="hand mb-1">chaque décision de la capitainerie, consignée à l'encre.</p>
            <div class="table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Quand</th><th>Capitaine</th><th>Action</th><th>Cible</th><th>Détails</th></tr></thead>
                    <tbody>
                    <?php foreach ($log as $l): ?>
                        <tr>
                            <td style="white-space:nowrap" title="<?= e($l['created_at']) ?>"><?= timeAgo($l['created_at']) ?></td>
                            <td><?= e($l['admin_name'] ?? '—') ?></td>
                            <td><span class="badge <?= in_array($l['action'], ['ban', 'delete_user'], true) ? 'badge-danger' : 'badge-sea' ?>"><?= e(adminActionLabel($l['action'])) ?></span></td>
                            <td><?= e($l['target_name'] ?? '—') ?></td>
                            <td class="muted" style="word-break:break-word"><?= e($l['details']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$log): ?>
                        <tr><td colspan="5" class="text-center muted">Le journal est encore vierge.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
