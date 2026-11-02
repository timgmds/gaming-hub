<?php
/**
 * Auto-test des garde-fous : scores solo (scoreCheck), anti-bruteforce de la connexion et Wordle du jour
 * évalué par le serveur. Les tentatives de connexion simulées sont faites dans une transaction annulée à la fin ;
 * les parties de Wordle sont jouées sur des jours fictifs (2000-01-0x) par un matelot temporaire supprimé à la fin
 * (ses parties, résultats et stats partent avec lui en cascade) : la base reste intacte.
 *
 *   docker compose exec app php bin/security-selftest.php
 */

if (PHP_SAPI !== 'cli') {
    exit("À lancer en ligne de commande.\n");
}

require dirname(__DIR__) . '/src/api.php'; // bootstrap + ApiException (levée par apiFail)

$errors = 0;

function check(bool $ok, string $label): void
{
    global $errors;
    $errors += $ok ? 0 : 1;
    echo ($ok ? '✔' : '✘') . " $label\n";
}

// ---------------------------------------------------------------------
// 1. Scores légitimes : les barèmes des jeux JS passent sans être modifiés
// ---------------------------------------------------------------------
$legit = 0;
$altered = [];
$expect = function (string $game, int $score, bool $won, float $duration, int $attempts = 0) use (&$legit, &$altered) {
    $sent = (int) round($duration); // GH.saveScore arrondit la durée
    [$got, $error] = scoreCheck(gameInfo($game), $score, $won, $sent, $attempts);
    $legit++;
    if ($error !== null || $got !== $score) {
        $altered[] = "$game score=$score won=" . (int) $won . " durée=$duration → " . ($error ?? $got);
    }
};

foreach ([1000, 2000, 3000] as $base) {                          // sudoku.js
    foreach ([20, 31, 100, 600, 1500, 3000] as $d) {
        foreach ([0, 3] as $err) {
            $expect('sudoku', (int) floor(max(50, $base - $d * 1.5 - $err * 50)), true, $d, $err);
        }
    }
}
foreach ([1000, 5000, 10000] as $base) {                         // demineur.js (chrono non entier)
    foreach ([1.4, 2.5, 30.6, 400.2, 4999.5, 6000] as $d) {
        $expect('demineur', (int) round(max(10, $base - $d * 2)), true, $d);
    }
}
foreach ([500, 1000, 2000] as $base) {                           // echecs.js
    foreach ([5, 60, 1500, 3000] as $d) {
        $expect('echecs', max(100, $base - $d), true, $d);
    }
}
foreach ([[20000, 300, true], [3500, 90, false], [120000, 2400, true], [0, 2, false]] as [$s, $d, $w]) { // 2048
    $expect('2048', $s, $w, $d);
}
foreach ([1, 2, 3, 4, 5, 6] as $a) {                             // wordle.js
    $expect('wordle', (7 - $a) * 10, true, 40, $a);
}
$expect('wordle', 0, false, 80, 7);
$expect('bataille', 1000, true, 95);
$expect('bataille', 0, false, 60);
$expect('puissance4', 500, true, 30);
$expect('puissance4', 0, false, 30);
check(!$altered, "$legit scores légitimes acceptés tels quels" . ($altered ? ' — modifiés : ' . implode(' | ', $altered) : ''));

// ---------------------------------------------------------------------
// 2. Scores impossibles : écrêtés ou refusés
// ---------------------------------------------------------------------
$cases = [
    ['2048 : 9 999 999 pts en 10 s', '2048', 9999999, false, 10, 0, 8800, null],
    ['Sudoku : 3 000 pts après 10 min', 'sudoku', 3000, true, 600, 0, 2101, null],
    ['Échecs : défaite qui marque des points', 'echecs', 2000, false, 300, 0, 0, null],
    ['Bataille : victoire à 999 999 pts', 'bataille', 999999, true, 120, 0, 1000, null],
    ['Wordle : victoire en 1 essai à 999 pts', 'wordle', 999, true, 20, 1, 60, null],
];
foreach ($cases as [$label, $game, $score, $won, $d, $a, $want, $wantError]) {
    [$got, $error] = scoreCheck(gameInfo($game), $score, $won, $d, $a);
    check($got === $want && $error === $wantError, "$label → $got");
}
$refused = [
    ['Sudoku gagné en 5 s', 'sudoku', 3000, true, 5, 0],
    ['Démineur gagné en 0 s', 'demineur', 10000, true, 0, 0],
    ['2048 gagné en 10 s', '2048', 20000, true, 10, 0],
    ['Wordle gagné en 0 essai', 'wordle', 60, true, 30, 0],
    ['Wordle gagné en 7 essais', 'wordle', 0, true, 30, 7],
];
foreach ($refused as [$label, $game, $score, $won, $d, $a]) {
    [, $error] = scoreCheck(gameInfo($game), $score, $won, $d, $a);
    check($error !== null, "$label refusé" . ($error ? " ($error)" : ''));
}
foreach (gameRegistry() as $slug => $g) {
    if (empty($g['server_only']) && empty($g['limits'])) {
        check(false, "$slug n'a pas de garde-fous de score");
    }
}

// ---------------------------------------------------------------------
// 3. Anti-bruteforce (dans une transaction annulée)
// ---------------------------------------------------------------------
$db = getDB();
$pdo = $db->getConnection();
$pdo->beginTransaction();
try {
    $victim = 'selftest_' . bin2hex(random_bytes(4));
    $other = 'selftest_' . bin2hex(random_bytes(4));
    $fromIp = function (string $ip, callable $fn) {
        $_SERVER['REMOTE_ADDR'] = $ip;
        return $fn();
    };
    $fail = function (string $ip, string $username, int $times) use ($fromIp) {
        $fromIp($ip, function () use ($username, $times) {
            for ($i = 0; $i < $times; $i++) {
                recordLoginFailure($username);
            }
        });
    };
    $lock = fn (string $ip, string $username) => $fromIp($ip, fn () => loginLockRemaining($username));

    // Adresses de documentation (RFC 5737) : aucune vraie tentative ne vient de là
    $fail('203.0.113.1', $victim, 4);
    check($lock('203.0.113.1', $victim) === 0, '4 échecs depuis une IP : pas encore bloqué');
    $fail('203.0.113.1', $victim, 1);
    check($lock('203.0.113.1', $victim) > 0, '5 échecs depuis une IP : compte bloqué pour cette IP');
    check($lock('203.0.113.2', $victim) === 0, 'le propriétaire se connecte toujours depuis une autre IP');
    check($lock('203.0.113.1', $other) === 0, 'les autres comptes restent ouverts depuis cette IP');

    $fail('203.0.113.3', $other, 20);
    check($lock('203.0.113.3', $victim) > 0, '20 échecs depuis une IP : IP bloquée pour tous les comptes');

    for ($i = 10; $i < 55; $i++) {                                   // attaque répartie : 1 échec par IP
        $fail("198.51.100.$i", $victim, 1);
    }
    check($lock('198.51.100.10', $victim) > 0, '50 échecs répartis : bloqué pour une IP qui a raté sur ce compte');
    check($lock('198.51.100.200', $victim) === 0, '50 échecs répartis : toujours ouvert pour une IP sans échec');
} catch (Throwable $ex) {
    check(false, get_class($ex) . ' : ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')');
} finally {
    $pdo->rollBack();
}

// ---------------------------------------------------------------------
// 4. Wordle du jour évalué par le serveur
// ---------------------------------------------------------------------
$short = fn (array $colors) => implode('', array_map(fn ($c) => $c[0], $colors)); // correct/present/absent → c/p/a
foreach ([
    ['LILAS', 'ALLER', 'pacpa'],   // le L bien placé est consommé avant le jaune
    ['AAAAA', 'ABORD', 'caaaa'],   // une seule lettre A dans la solution
    ['LLLLL', 'ALLER', 'accaa'],
    ['SASSE', 'ESSAI', 'ppcap'],   // deux S dans la solution, trois dans l'essai
    ['ABORD', 'ABORD', 'ccccc'],
] as [$guess, $target, $want]) {
    $got = $short(wordleColors($guess, $target));
    check($got === $want, "couleurs $guess / $target → $got" . ($got === $want ? '' : " (attendu $want)"));
}

[$words, $index] = wordleDictionary();
$word = dailyWordleWord('2000-01-01');
check(isset($index[$word]) && $word === dailyWordleWord('2000-01-01'), 'mot du jour stable et dans le dictionnaire');
$byDay = array_map(fn ($d) => dailyWordleWord("2000-02-$d"), ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10']);
$otherKey = array_map(fn ($d) => dailyWordleWord("2000-02-$d", 'une-autre-cle'), ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10']);
check(count(array_unique($byDay)) >= 8, 'le mot change d\'un jour à l\'autre');
check($byDay !== $otherKey, 'le mot dépend de la clé secrète (APP_KEY)');
if (env('APP_KEY', '') === '') {
    echo "⚠ APP_KEY absente du .env : le mot du jour utilise la clé de repli (identifiants de la base)\n";
}

$uid = null;
try {
    $created = createUser('selftest_' . bin2hex(random_bytes(4)), bin2hex(random_bytes(16)));
    $uid = $created['user_id'];
    $refused = function (callable $fn): ?int {
        try {
            $fn();
        } catch (ApiException $e) {
            return $e->getCode();
        }
        return null;
    };
    $wrong = array_values(array_filter(array_slice($words, 0, 20), fn ($w) => $w !== $word));

    // Victoire au 6e essai
    $start = dailyWordleStart($uid, '2000-01-01');
    check(!$start['finished'] && $start['word'] === null && !$start['guesses'], 'ouverture : partie vierge, mot caché');
    check($refused(fn () => dailyWordleGuess($uid, 'AB', '2000-01-01')) === 400, 'mot de 2 lettres refusé');
    check($refused(fn () => dailyWordleGuess($uid, 'ZZZZZ', '2000-01-01')) === 422, 'mot hors dictionnaire refusé');
    $leak = false;
    for ($i = 0; $i < 5; $i++) {
        $res = dailyWordleGuess($uid, strtolower($wrong[$i]), '2000-01-01');
        $leak = $leak || str_contains(json_encode($res), $word) || $res['finished'] || $res['row'] !== $i;
    }
    $state = dailyWordleStart($uid, '2000-01-01');
    $leak = $leak || str_contains(json_encode($state), $word);
    check(!$leak, '5 essais ratés : le mot n\'apparaît dans aucune réponse');
    check(count($state['guesses']) === 5 && $state['guesses'][4]['colors'] === wordleColors($wrong[4], $word), 'reprise : 5 essais et leurs couleurs (les refusés n\'ont rien coûté)');
    $res = dailyWordleGuess($uid, $word, '2000-01-01');
    check($res['finished'] && $res['won'] && $res['attempts'] === 6 && $res['word'] === $word && $res['score'] === 10, 'victoire au 6e essai : 10 pts, mot révélé');
    $row = getDB()->fetch("SELECT won, attempts, score FROM daily_results WHERE user_id = ? AND day = '2000-01-01' AND game = 'wordle'", [$uid]);
    check($row && (int) $row['won'] === 1 && (int) $row['attempts'] === 6 && (int) $row['score'] === 10, 'daily_results écrit par le serveur');
    check((int) getDB()->value("SELECT won FROM game_stats WHERE user_id = ? AND game_type = 'wordle'", [$uid]) === 1, 'stats du Wordle mises à jour');
    check($refused(fn () => dailyWordleGuess($uid, $wrong[0], '2000-01-01')) === 409, 'essai après la fin refusé');
    $state = dailyWordleStart($uid, '2000-01-01');
    check($state['finished'] && $state['won'] && $state['word'] === $word, 'partie finie : mot donné à la reprise');

    // Défaite en 6 essais
    $word2 = dailyWordleWord('2000-01-02');
    $wrong2 = array_values(array_filter($wrong, fn ($w) => $w !== $word2));
    $leak = false;
    for ($i = 0; $i < 6; $i++) {
        $res = dailyWordleGuess($uid, $wrong2[$i], '2000-01-02');
        $leak = $leak || ($i < 5 && str_contains(json_encode($res), $word2));
    }
    check(!$leak && $res['finished'] && !$res['won'] && $res['attempts'] === 7 && $res['score'] === 0 && $res['word'] === $word2, 'défaite : 7 essais au classement, 0 pt, mot révélé au 6e seulement');
    check($refused(fn () => dailyWordleGuess($uid, $wrong2[0], '2000-01-02')) === 409, 'pas de 7e essai');

    // Partie enregistrée par l'ancien client (résultat sans progression)
    getDB()->execute("INSERT INTO daily_results (user_id, day, game, won, score, attempts, duration) VALUES (?, '2000-01-03', 'wordle', 1, 40, 3, 50)", [$uid]);
    $state = dailyWordleStart($uid, '2000-01-03');
    check($state['finished'] && $state['won'] && $state['attempts'] === 3 && !$state['guesses'], 'ancien résultat : partie affichée finie');
    check($refused(fn () => dailyWordleGuess($uid, $wrong[0], '2000-01-03')) === 409, 'ancien résultat : plus d\'essai possible');
} catch (Throwable $ex) {
    check(false, get_class($ex) . ' : ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')');
} finally {
    if ($uid) {
        getDB()->execute('DELETE FROM users WHERE id = ?', [$uid]);
    }
}

echo $errors ? "\n$errors erreur(s).\n" : "\nTout est OK ✅ (aucune donnée n'a été conservée)\n";
exit($errors ? 1 : 0);
