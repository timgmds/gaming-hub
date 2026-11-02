<?php
/**
 * Vérifie le générateur de coups des échecs (perft : nombre de positions
 * atteignables, comparé aux valeurs de référence connues).
 *
 *   docker compose exec app php bin/chess-selftest.php
 */

if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}

require dirname(__DIR__) . '/src/Chess/Chess.php';

$cases = [
    ['Départ', Chess::START, [1 => 20, 2 => 400, 3 => 8902, 4 => 197281]],
    ['Kiwipete (roques, clouages)', 'r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq - 0 1', [1 => 48, 2 => 2039, 3 => 97862]],
    ['Prise en passant', '8/2p5/3p4/KP5r/1R3p1k/8/4P1P1/8 w - - 0 1', [1 => 14, 2 => 191, 3 => 2812]],
    ['Promotions', 'rnbq1k1r/pp1Pbppp/2p5/8/2B5/8/PPP1NnPP/RNBQK2R w KQ - 1 8', [1 => 44, 2 => 1486, 3 => 62379]],
    ['Échecs à la découverte', 'r3k2r/Pppp1ppp/1b3nbN/nP6/BBP1P3/q4N2/Pp1P2PP/R2Q1RK1 w kq - 0 1', [1 => 6, 2 => 264]],
];

$errors = 0;
foreach ($cases as [$label, $fen, $expected]) {
    $game = Chess::fromFen($fen);
    foreach ($expected as $depth => $count) {
        $t = microtime(true);
        $got = $game->perft($depth);
        $ok = $got === $count;
        $errors += $ok ? 0 : 1;
        printf("%s %-32s profondeur %d : %6d (attendu %6d) %.2fs\n", $ok ? '✔' : '✘', $label, $depth, $got, $count, microtime(true) - $t);
    }
}

// Fins de partie
$checks = [
    ['Mat du berger', 'r1bqkb1r/pppp1Qpp/2n2n2/4p3/2B1P3/8/PPPP1PPP/RNB1K1NR b KQkq - 0 4', 'checkmate'],
    ['Pat', '7k/5Q2/6K1/8/8/8/8/8 b - - 0 1', 'stalemate'],
    ['Matériel insuffisant', '8/8/4k3/8/8/3NK3/8/8 w - - 0 1', 'material'],
    ['Règle des 50 coups', '8/8/4k3/8/8/3RK3/8/8 w - - 100 80', 'draw50'],
];
foreach ($checks as [$label, $fen, $want]) {
    $got = Chess::fromFen($fen)->status();
    $ok = $got === $want;
    $errors += $ok ? 0 : 1;
    printf("%s %-32s %s\n", $ok ? '✔' : '✘', $label, $got);
}

// Coups illégaux refusés / FEN cohérente
$g = Chess::fromFen(Chess::START);
$seq = ['e2e4', 'e7e5', 'g1f3', 'b8c6', 'f1c4', 'g8f6', 'e1g1'];
foreach ($seq as $uci) {
    if (!$g->play($uci)) {
        $errors++;
        echo "✘ coup légal refusé : $uci\n";
    }
}
$fenOk = $g->fen() === 'r1bqkb1r/pppp1ppp/2n2n2/4p3/2B1P3/5N2/PPPP1PPP/RNBQ1RK1 b kq - 5 4';
$illegal = $g->play('e8g8') === null && $g->play('a7a5x') === null && $g->play('d8h4') === null;
$errors += ($fenOk ? 0 : 1) + ($illegal ? 0 : 1);
echo ($fenOk ? '✔' : '✘') . " FEN après roque : {$g->fen()}\n";
echo ($illegal ? '✔' : '✘') . " coups illégaux refusés\n";

echo $errors === 0 ? "\nTout est bon ✔\n" : "\n$errors erreur(s) ✘\n";
exit($errors === 0 ? 0 : 1);
