<?php
/**
 * Diagnostic : vérifie l'environnement et la base sans rien laisser derrière
 * (les écritures de test sont faites dans une transaction annulée).
 */
require_once ROOT_PATH . '/src/Poker/HandEvaluator.php';

$results = [];
$check = function (string $name, callable $test) use (&$results) {
    try {
        $message = $test();
        $results[] = ['name' => $name, 'success' => true, 'message' => $message ?: 'OK'];
    } catch (Throwable $e) {
        $results[] = ['name' => $name, 'success' => false, 'message' => $e->getMessage()];
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? null)) {
    $db = getDB();

    $check('Version de PHP', function () {
        if (PHP_VERSION_ID < 80000) throw new RuntimeException('PHP ' . PHP_VERSION . ' : PHP 8.0 minimum requis');
        return 'PHP ' . PHP_VERSION;
    });

    $check('Connexion à la base', function () use ($db) {
        return 'Serveur ' . $db->value('SELECT VERSION()') . ' — base ' . $db->value('SELECT DATABASE()');
    });

    $check('Tables présentes', function () use ($db) {
        $expected = ['users', 'user_activity', 'chat_messages', 'game_stats', 'score_history',
                     'multiplayer_rooms', 'match_history_multi', 'poker_tables', 'poker_players', 'poker_chat',
                     'friendships', 'achievements', 'user_achievements', 'login_attempts', 'password_resets',
                     'notifications', 'ratings', 'daily_results', 'daily_progress', 'admin_log'];
        $existing = array_map(function ($row) { return array_values($row)[0]; }, $db->fetchAll('SHOW TABLES'));
        $missing = array_diff($expected, $existing);
        if ($missing) throw new RuntimeException('Manquantes : ' . implode(', ', $missing) . ' → importez database/schema.sql (base neuve) ou les migrations de database/migrations/');
        return count($expected) . ' tables trouvées';
    });

    $check('Schéma v3 (poker + Puissance 4)', function () use ($db) {
        $db->value('SELECT total_bet FROM poker_players LIMIT 1');
        $db->value('SELECT status FROM multiplayer_rooms LIMIT 1');
        return 'Colonnes à jour';
    });

    $check('Schéma v4 (Pavillon noir)', function () use ($db) {
        $db->value('SELECT banned_until FROM users LIMIT 1');
        $codes = array_column($db->fetchAll('SELECT code FROM achievements WHERE code IS NOT NULL'), 'code');
        $missing = array_diff(array_keys(achievementDefinitions()), $codes);
        if ($missing) throw new RuntimeException('Sceaux non synchronisés : ' . implode(', ', $missing));
        return count(achievementDefinitions()) . ' sceaux, colonnes v4 présentes';
    });

    $check("Moteur d'échecs (perft)", function () {
        foreach ([1 => 20, 2 => 400, 3 => 8902] as $depth => $nodes) {
            $n = Chess::fromFen(Chess::START)->perft($depth);
            if ($n !== $nodes) throw new RuntimeException("perft($depth) = $n au lieu de $nodes");
        }
        $m = Chess::fromFen(Chess::START);
        foreach (['f2f3', 'e7e5', 'g2g4', 'd8h4'] as $uci) $m->play($uci);
        if ($m->status() !== 'checkmate') throw new RuntimeException('Mat du fou non détecté');
        return 'perft(3) = 8 902, mat détecté';
    });

    $check('Défi du jour', function () {
        $a = dailySeed('sudoku');
        if ($a !== dailySeed('sudoku') || $a === dailySeed('demineur')) throw new RuntimeException('Graine instable');
        $word = dailyWordleWord(); // jamais affiché
        if ($word !== dailyWordleWord() || !isset(wordleDictionary()[1][$word])) throw new RuntimeException('Mot du jour instable');
        return 'Défi n°' . dailyNumber() . ', graines et mot du jour stables'
            . (env('APP_KEY', '') === '' ? ' — ⚠ APP_KEY absente du .env : clé de repli' : '');
    });

    $check('Ancien trigger du chat supprimé', function () use ($db) {
        if ($db->fetch("SHOW TRIGGERS WHERE `Trigger` = 'cleanup_old_messages'")) {
            throw new RuntimeException('Le trigger bloque l\'envoi de messages → lancez la migration database/migrations/2026-10-08_v3.sql');
        }
        return 'Aucun trigger bloquant';
    });

    $check('Écriture (transaction annulée)', function () use ($db) {
        $pdo = $db->getConnection();
        $pdo->beginTransaction();
        try {
            $id = $db->insert('INSERT INTO users (username, password) VALUES (?, ?)', ['diag_' . bin2hex(random_bytes(4)), 'x']);
            recordGameResult($id, '2048', true, 1234, 60);
            $db->insert('INSERT INTO chat_messages (user_id, message) VALUES (?, ?)', [$id, 'test']);
            $stats = getUserStats($id);
            if (($stats['2048']['best_score'] ?? 0) !== 1234) throw new RuntimeException('Statistiques incohérentes');
        } finally {
            $pdo->rollBack();
        }
        return 'Inscription, score et chat OK';
    });

    $check('Évaluateur de mains de poker', function () {
        $cases = [
            [['A-S', 'K-S'], ['Q-S', 'J-S', '10-S', '2-D', '3-C'], 'Quinte flush royale'],
            [['A-H', '2-D'], ['3-S', '4-C', '5-H', 'K-D', 'K-C'], 'Suite hauteur 5'],
            [['K-H', 'K-D'], ['4-S', '4-C', '9-H', '2-D', '7-C'], 'Deux paires, Rois et 4'],
        ];
        foreach ($cases as [$hand, $board, $expected]) {
            $name = HandEvaluator::evaluate(array_merge($hand, $board))['name'];
            if ($name !== $expected) throw new RuntimeException("Attendu « $expected », obtenu « $name »");
        }
        // Double paire : KK44 doit battre KK33 même avec un meilleur kicker
        $a = HandEvaluator::rank(['K-H', 'K-D', '4-S', '4-C', '2-H']);
        $b = HandEvaluator::rank(['K-S', 'K-C', '3-S', '3-C', 'A-H']);
        if ($a <= $b) throw new RuntimeException('Départage des doubles paires incorrect');
        return 'Combinaisons et départages corrects';
    });
}
?>
<div class="container">
    <?php view('partials/admin-head', ['title' => 'Diagnostic', 'hand' => 'on sonde la coque avant de prendre le large', 'current' => 'admin-tests']) ?>
    <form method="POST" class="mb-1">
        <?= csrfField() ?>
        <button type="submit" class="btn btn-primary"><?= icon('gear') ?>Lancer les tests</button>
    </form>

    <?php if ($results): ?>
        <?php $passed = count(array_filter($results, function ($r) { return $r['success']; })); ?>
        <div class="admin-section">
            <h2><?= $passed ?>/<?= count($results) ?> tests réussis</h2>
            <?php foreach ($results as $r): ?>
                <div class="test-result <?= $r['success'] ? 'success' : 'error' ?>">
                    <div class="test-name"><?= icon($r['success'] ? 'check' : 'x') ?> <?= e($r['name']) ?></div>
                    <div class="test-message"><?= e($r['message']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="admin-section text-center muted">
            Vérifie PHP, la base, le schéma v4, les moteurs de poker et d'échecs. Rien n'est modifié.
        </div>
    <?php endif; ?>
</div>
