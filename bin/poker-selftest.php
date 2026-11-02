<?php
/**
 * Auto-test du moteur de poker : simule des centaines de mains (1 humain qui joue
 * au hasard + des bots) et vérifie à chaque étape qu'aucun jeton n'est créé ni perdu.
 * Tout se passe dans une transaction annulée à la fin : la base reste intacte.
 *
 *   docker compose exec app php bin/poker-selftest.php [nombre_de_mains]
 */

if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';
require ROOT_PATH . '/src/Poker/PokerEngine.php';

$targetHands = max(1, (int) ($argv[1] ?? 300));
$db = getDB();
$pdo = $db->getConnection();
$errors = 0;

function fail(string $message): void
{
    global $errors;
    $errors++;
    fwrite(STDERR, "✘ $message\n");
}

// ---------------------------------------------------------------------
// 1. Évaluateur de mains
// ---------------------------------------------------------------------
$cases = [
    // [cartes, nom attendu]
    [['A-S', 'K-S', 'Q-S', 'J-S', '10-S', '2-D', '3-C'], 'Quinte flush royale'],
    [['9-H', '8-H', '7-H', '6-H', '5-H', 'A-D', 'A-C'], 'Quinte flush hauteur 9'],
    [['7-S', '7-H', '7-D', '7-C', 'K-H', '2-D', '3-C'], 'Carré de 7'],
    [['K-S', 'K-H', 'K-D', '4-C', '4-H', '2-D', '3-C'], 'Full, Rois par les 4'],
    [['A-H', '9-H', '7-H', '4-H', '2-H', 'K-D', 'Q-C'], 'Couleur hauteur As'],
    [['A-H', '2-D', '3-S', '4-C', '5-H', 'K-D', 'K-C'], 'Suite hauteur 5'],
    [['Q-H', 'Q-D', 'Q-S', '9-C', '4-H', '2-D', '3-C'], 'Brelan de Dames'],
    [['A-H', 'A-D', '8-S', '8-C', '4-H', '2-D', '3-C'], "Deux paires, As et 8"],
    [['A-H', 'A-D', '9-S', '8-C', '4-H', '2-D', '3-C'], "Paire d'As"],
    [['A-H', 'J-D', '9-S', '8-C', '4-H', '2-D', '3-C'], 'Carte haute : As'],
];
foreach ($cases as [$cards, $expected]) {
    $name = HandEvaluator::evaluate($cards)['name'];
    if ($name !== $expected) {
        fail("Évaluateur : attendu « $expected », obtenu « $name »");
    }
}
$comparisons = [
    // [main gagnante, main perdante, description]
    [['K-H', 'K-D', '4-S', '4-C', '2-H'], ['K-S', 'K-C', '3-S', '3-C', 'A-H'], 'KK44 > KK33+As'],
    [['6-H', '5-D', '4-S', '3-C', '2-H'], ['A-S', '2-C', '3-S', '4-C', '5-D'], 'suite au 6 > roue'],
    [['3-H', '3-D', '3-S', '2-C', '2-H'], ['2-S', '2-D', '2-C', 'A-C', 'A-H'], 'full 333/22 > full 222/AA'],
    [['A-H', 'A-D', 'K-S', '4-C', '2-H'], ['A-S', 'A-C', 'Q-S', 'J-C', '10-H'], 'kicker Roi > kicker Dame'],
];
foreach ($comparisons as [$win, $lose, $label]) {
    if (HandEvaluator::rank($win) <= HandEvaluator::rank($lose)) {
        fail("Départage incorrect : $label");
    }
}
echo $errors ? '' : "✔ Évaluateur de mains : " . (count($cases) + count($comparisons)) . " vérifications OK\n";

// ---------------------------------------------------------------------
// 2. Simulation de parties
// ---------------------------------------------------------------------
$pdo->beginTransaction();
try {
    $start = microtime(true);
    $userId = $db->insert('INSERT INTO users (username, password) VALUES (?, ?)', ['selftest_' . bin2hex(random_bytes(3)), 'x']);
    $tableId = $db->insert(
        "INSERT INTO poker_tables (name, host_id, starting_chips, small_blind, big_blind, min_raise, board_cards, deck)
         VALUES ('Selftest', ?, 1000, 10, 20, 20, '[]', '[]')",
        [$userId]
    );

    $engine = function () use ($db, $tableId, $userId): PokerEngine {
        $e = new PokerEngine($db, $tableId);
        $e->load();
        $e->instant = true;
        $e->ping($userId);
        return $e;
    };

    $e = $engine();
    $e->join($userId);
    for ($i = 0; $i < 4; $i++) {
        $e->addBot($userId);
    }
    $expectedTotal = 5 * 1000;
    $e->start($userId);

    $stats = ['showdowns' => 0, 'folds' => 0, 'side_pots' => 0, 'splits' => 0, 'human_moves' => 0, 'rebuys' => 0];
    $lastHand = 0;
    $steps = 0;

    while ($steps++ < $targetHands * 200) {
        $e = $engine();
        $state = $e->state($userId);
        $t = $state['table'];

        // --- Invariant : conservation des jetons ---
        $rows = $db->fetchAll('SELECT chips, total_bet, status FROM poker_players WHERE table_id = ?', [$tableId]);
        $chips = array_sum(array_column($rows, 'chips'));
        $bets = array_sum(array_column($rows, 'total_bet'));
        $inPlay = in_array($t['state'], ['preflop', 'flop', 'turn', 'river'], true);
        $total = $inPlay ? $chips + $bets : $chips;
        if ($total !== $expectedTotal) {
            fail("Main {$t['hand_number']} ({$t['state']}) : $total jetons au lieu de $expectedTotal");
            break;
        }
        foreach ($rows as $r) {
            if ($r['chips'] < 0) fail("Tapis négatif ({$r['chips']}) main {$t['hand_number']}");
        }

        if ($t['hand_number'] !== $lastHand) {
            $lastHand = $t['hand_number'];
            if ($lastHand > $targetHands) break;
        }
        if ($t['state'] === 'showdown' && $t['winner_msg'] !== '' && empty($counted[$lastHand])) {
            $counted[$lastHand] = true;
            if (str_contains($t['winner_msg'], "s'est couché")) $stats['folds']++; else $stats['showdowns']++;
            if (str_contains($t['winner_msg'], 'pot annexe')) $stats['side_pots']++;
            if (str_contains($t['winner_msg'], 'partagent')) $stats['splits']++;
        }

        $me = $state['me'];

        // Plus assez de joueurs : on recave l'humain et on remplace les bots ruinés
        if ($t['state'] === 'waiting' || ($t['state'] === 'showdown' && $me && $me['can_rebuy'])) {
            if ($me && $me['can_rebuy']) {
                $e->rebuy($userId);
                $expectedTotal += 1000;
                $stats['rebuys']++;
            }
            foreach ($state['players'] as $p) {
                if ($p['is_bot'] && $p['chips'] === 0) {
                    $e->kickBot($userId, $p['position']);
                    $e->addBot($userId);
                    $expectedTotal += 1000;
                }
            }
            if ($t['state'] === 'waiting') {
                $e->start($userId);
            }
            continue;
        }

        if ($me && $me['my_turn']) {
            $stats['human_moves']++;
            $roll = random_int(1, 100);
            if ($roll <= 12) {
                $e->act($userId, 'fold');
            } elseif ($roll <= 60 || !$me['can_raise']) {
                $e->act($userId, $me['can_check'] ? 'check' : 'call');
            } elseif ($roll <= 95) {
                $e->act($userId, 'raise', random_int($me['min_raise_to'], max($me['min_raise_to'], min($me['max_raise_to'], $me['min_raise_to'] * 3))));
            } else {
                $e->act($userId, 'allin');
            }
        } else {
            $e->tick();
        }
    }

    $hands = min($lastHand, $targetHands);
    if ($hands < $targetHands) {
        fail("Seulement $hands mains jouées sur $targetHands (partie bloquée ?) — état : {$t['state']}, tour : {$t['turn_pos']}");
    }

    $played = (int) $db->value("SELECT played FROM game_stats WHERE user_id = ? AND game_type = 'poker'", [$userId]);
    printf(
        "✔ %d mains simulées en %.1fs — %d abattages, %d gagnées sur abandon, %d pots annexes, %d partages, %d actions humaines, %d recaves, %d mains comptées au classement\n",
        $hands, microtime(true) - $start, $stats['showdowns'], $stats['folds'], $stats['side_pots'],
        $stats['splits'], $stats['human_moves'], $stats['rebuys'], $played
    );
} catch (Throwable $ex) {
    fail(get_class($ex) . ' : ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')');
} finally {
    $pdo->rollBack();
}

echo $errors ? "\n$errors erreur(s).\n" : "\nTout est OK ✅ (aucune donnée n'a été conservée)\n";
exit($errors ? 1 : 0);
