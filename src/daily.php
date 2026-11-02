<?php
/**
 * Défi du jour : la même grille pour tout le monde (Wordle, Sudoku, Démineur),
 * une seule tentative par jour, un classement quotidien et une série de jours.
 * Sudoku et Démineur : grille générée côté navigateur à partir d'une graine commune.
 * Wordle (« server ») : le mot reste sur le serveur, qui évalue chaque essai (public/api/daily.php).
 */

function dailyGames(): array
{
    return [
        'wordle'   => ['label' => 'Le mot du jour', 'hint' => 'Trouve-le en un minimum d\'essais', 'sort' => 'attempts', 'server' => true],
        'sudoku'   => ['label' => 'La grille du jour', 'hint' => 'Niveau moyen, le chrono tourne', 'sort' => 'duration'],
        'demineur' => ['label' => 'La cale du jour', 'hint' => 'Niveau intermédiaire, sans exploser', 'sort' => 'duration'],
    ];
}

function dailyDay(): string
{
    return date('Y-m-d');
}

/** Graine commune à tous les joueurs pour un jeu et un jour */
function dailySeed(string $game, ?string $day = null): int
{
    return crc32('gaminghub|' . ($day ?? dailyDay()) . '|' . $game) & 0x7fffffff;
}

/** Numéro du défi (affiché « Défi n°42 ») */
function dailyNumber(?string $day = null): int
{
    return (int) floor((strtotime($day ?? dailyDay()) - strtotime('2026-10-01')) / 86400) + 1;
}

/** Résultats d'un joueur pour un jour : [game => row] */
function dailyResultsOf(int $userId, ?string $day = null): array
{
    $rows = getDB()->fetchAll(
        'SELECT game, won, score, attempts, duration FROM daily_results WHERE user_id = ? AND day = ?',
        [$userId, $day ?? dailyDay()]
    );
    $out = [];
    foreach ($rows as $row) {
        $out[$row['game']] = array_map('intval', array_diff_key($row, ['game' => 1])) ;
    }
    return $out;
}

/** Nombre de jours consécutifs (jusqu'à aujourd'hui ou hier) avec au moins un défi joué */
function dailyStreak(int $userId): int
{
    $days = getDB()->fetchAll(
        'SELECT DISTINCT day FROM daily_results WHERE user_id = ? ORDER BY day DESC LIMIT 400',
        [$userId]
    );
    $set = array_flip(array_column($days, 'day'));
    $cursor = new DateTimeImmutable('today');
    if (!isset($set[$cursor->format('Y-m-d')])) {
        $cursor = $cursor->modify('-1 day'); // la série tient encore si on a joué hier
    }
    $streak = 0;
    while (isset($set[$cursor->format('Y-m-d')])) {
        $streak++;
        $cursor = $cursor->modify('-1 day');
    }
    return $streak;
}

function dailyLeaderboard(string $game, ?string $day = null, int $limit = 20): array
{
    $sort = (dailyGames()[$game]['sort'] ?? 'duration') === 'attempts'
        ? 'd.won DESC, d.attempts ASC, d.duration ASC'
        : 'd.won DESC, d.duration ASC, d.score DESC';
    return getDB()->fetchAll(
        "SELECT u.id, u.username, d.won, d.score, d.attempts, d.duration
         FROM daily_results d JOIN users u ON u.id = d.user_id
         WHERE d.day = ? AND d.game = ?
         ORDER BY $sort, d.created_at ASC LIMIT " . max(1, min(100, $limit)),
        [$day ?? dailyDay(), $game]
    );
}

function dailyParticipants(?string $day = null): int
{
    return (int) getDB()->value('SELECT COUNT(DISTINCT user_id) FROM daily_results WHERE day = ?', [$day ?? dailyDay()]);
}

/** Rang d'un résultat dans le classement du jour (mêmes critères que dailyLeaderboard) */
function dailyRank(string $game, int $userId, bool $won, int $attempts, int $duration, ?string $day = null): int
{
    $byAttempts = (dailyGames()[$game]['sort'] ?? 'duration') === 'attempts';
    return 1 + count(array_filter(
        dailyLeaderboard($game, $day, 100),
        fn ($r) => (int) $r['id'] !== $userId && (
            $r['won'] > (int) $won
            || ($r['won'] == (int) $won && ($byAttempts
                ? [$r['attempts'], $r['duration']] < [$attempts, $duration]
                : $r['duration'] < $duration))
        )
    ));
}

/** Configuration injectée dans la page d'un jeu lancé en mode « défi du jour » */
function dailyClientConfig(string $game): ?array
{
    if (empty($_GET['daily']) || !isset(dailyGames()[$game])) {
        return null;
    }
    $userId = getUserId();
    $config = [
        'game' => $game,
        'day' => dailyDay(),
        'number' => dailyNumber(),
        'done' => dailyResultsOf($userId)[$game] ?? null,
    ];
    // Un jeu évalué par le serveur n'a pas besoin de graine : la page ne reçoit rien qui mène à la solution
    if (empty(dailyGames()[$game]['server'])) {
        $config['seed'] = dailySeed($game);
    } else {
        $config['server'] = true;
    }
    return $config;
}

// ---------------------------------------------------------------------
// Mot du jour évalué par le serveur, essai par essai : le navigateur ne reçoit
// que les couleurs de ses essais, et le mot une fois sa partie finie.
// Partie en cours dans daily_progress : state = {"answer": mot, "guesses": [essais]}.
// ---------------------------------------------------------------------

/**
 * Clé secrète du défi : APP_KEY du .env. Sans elle, repli sur une clé dérivée des identifiants de la base
 * (secrets eux aussi) : ça marche, mais changer le mot de passe de la base change le mot du jour, et le mot de
 * passe de dev par défaut est public. En production, toujours définir APP_KEY.
 */
function dailySecret(): string
{
    $key = (string) env('APP_KEY', '');
    if ($key !== '') {
        return $key;
    }
    return hash('sha256', 'gaminghub-daily|' . env('DB_PASS', '') . '|' . env('DB_NAME', 'gaminghub') . '|' . env('DB_USER', 'root'));
}

/** Dictionnaire du Wordle (le fichier que charge aussi le navigateur) : [liste des mots, mot => position] */
function wordleDictionary(): array
{
    static $dict = null;
    if ($dict === null) {
        $file = PUBLIC_PATH . '/assets/data/words_fr_5.json';
        $words = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($words) || !$words) {
            throw new RuntimeException('Dictionnaire du Wordle illisible : ' . $file);
        }
        $words = array_values(array_map('strtoupper', $words));
        $dict = [$words, array_flip($words)];
    }
    return $dict;
}

/** Mot du jour : HMAC du jour avec la clé secrète, donc incalculable sans le serveur (même à l'avance) */
function dailyWordleWord(?string $day = null, ?string $secret = null): string
{
    [$words] = wordleDictionary();
    $hash = hash_hmac('sha256', 'wordle|' . ($day ?? dailyDay()), $secret ?? dailySecret());
    return $words[hexdec(substr($hash, 0, 8)) % count($words)];
}

/** Couleurs d'un essai : même algorithme que revealRow() dans wordle.js (chaque lettre de la solution ne sert qu'une fois) */
function wordleColors(string $guess, string $target): array
{
    $g = str_split($guess);
    $t = str_split($target);
    $colors = array_fill(0, count($g), 'absent');
    foreach ($g as $i => $letter) {
        if ($letter === ($t[$i] ?? null)) {
            $colors[$i] = 'correct';
            $g[$i] = $t[$i] = null;
        }
    }
    foreach ($g as $i => $letter) {
        if ($letter !== null && ($idx = array_search($letter, $t, true)) !== false) {
            $colors[$i] = 'present';
            $t[$idx] = null;
        }
    }
    return $colors;
}

/**
 * Crée la partie du jour si elle n'existe pas : le chrono part à l'ouverture du défi (comme Sudoku et Démineur)
 * et survit aux rechargements. Le mot est figé dans la partie : définir ou changer APP_KEY en cours de journée
 * ne casse pas une partie commencée.
 */
function dailyWordleOpen(int $userId, string $day): void
{
    getDB()->execute(
        "INSERT IGNORE INTO daily_progress (user_id, day, game, state) VALUES (?, ?, 'wordle', ?)",
        [$userId, $day, json_encode(['answer' => dailyWordleWord($day), 'guesses' => []])]
    );
}

/**
 * Ouvre (ou reprend) la partie du jour d'un joueur : essais joués avec leurs couleurs. Le mot n'est donné qu'une
 * fois la partie finie, y compris pour une partie enregistrée par l'ancien client (sans progression : grille vide).
 */
function dailyWordleStart(int $userId, ?string $day = null): array
{
    $day ??= dailyDay();
    $db = getDB();
    $key = [$userId, $day];
    $result = $db->fetch("SELECT won, attempts FROM daily_results WHERE user_id = ? AND day = ? AND game = 'wordle'", $key);
    if ($result === null) {
        dailyWordleOpen($userId, $day);
    }
    $progress = $db->fetch("SELECT state, finished_at FROM daily_progress WHERE user_id = ? AND day = ? AND game = 'wordle'", $key);
    $state = $progress ? json_decode($progress['state'], true) : [];
    $answer = $state['answer'] ?? dailyWordleWord($day);
    $guesses = $state['guesses'] ?? [];
    $finished = $result !== null || ($progress['finished_at'] ?? null) !== null;

    return [
        'day' => $day,
        'guesses' => array_map(fn ($w) => ['word' => $w, 'colors' => wordleColors($w, $answer)], $guesses),
        'finished' => $finished,
        'won' => $result !== null ? (bool) $result['won'] : $finished && end($guesses) === $answer,
        'attempts' => $result !== null ? (int) $result['attempts'] : count($guesses),
        'word' => $finished ? $answer : null,
    ];
}

/**
 * Joue un essai du Wordle du jour. Un mot invalide ou hors dictionnaire est refusé sans coûter d'essai.
 * La fin de partie écrit daily_results et les stats (recordGameResult) dans la même transaction, puis les sceaux.
 */
function dailyWordleGuess(int $userId, string $word, ?string $day = null): array
{
    $day ??= dailyDay();
    $word = strtoupper(trim($word));
    if (!preg_match('/^[A-Z]{5}$/', $word)) {
        apiFail('Mot invalide.');
    }
    if (!isset(wordleDictionary()[1][$word])) {
        apiFail("Ce mot n'est pas dans la liste", 422);
    }

    $db = getDB();
    $key = [$userId, $day];
    if ($db->value("SELECT 1 FROM daily_results WHERE user_id = ? AND day = ? AND game = 'wordle'", $key)) {
        apiFail("Tu as déjà relevé ce défi aujourd'hui. Reviens demain !", 409);
    }
    // Normalement déjà créée par dailyWordleStart() ; hors transaction, pour que deux premiers essais
    // simultanés ne gardent pas chacun un verrou partagé sur la ligne
    dailyWordleOpen($userId, $day);

    $limits = gameInfo('wordle')['limits'];
    $out = $db->transaction(function (Database $db) use ($userId, $day, $key, $word, $limits) {
        $row = $db->fetch(
            "SELECT state, finished_at, TIMESTAMPDIFF(SECOND, started_at, NOW()) AS elapsed
             FROM daily_progress WHERE user_id = ? AND day = ? AND game = 'wordle' FOR UPDATE",
            $key
        );
        $state = json_decode($row['state'], true);
        $max = $limits['max_attempts'];
        if ($row['finished_at'] !== null || count($state['guesses']) >= $max) {
            apiFail('Ta partie du jour est déjà terminée.', 409);
        }

        $state['guesses'][] = $word;
        $tries = count($state['guesses']);
        $won = $word === $state['answer'];
        $finished = $won || $tries >= $max;
        $db->execute(
            "UPDATE daily_progress SET state = ?" . ($finished ? ', finished_at = NOW()' : '') . " WHERE user_id = ? AND day = ? AND game = 'wordle'",
            [json_encode($state), ...$key]
        );
        $out = ['row' => $tries - 1, 'colors' => wordleColors($word, $state['answer']), 'finished' => $finished, 'won' => $won, 'attempts' => $tries];
        if (!$finished) {
            return $out;
        }

        // Défaite : toujours classée après les victoires (comme score.php)
        $out['attempts'] = $won ? $tries : $max + 1;
        $out['score'] = $won ? ($max + 1 - $tries) * $limits['attempt_score'] : 0;
        $out['duration'] = max(0, (int) $row['elapsed']);
        $out['word'] = $state['answer'];
        $db->execute(
            "INSERT INTO daily_results (user_id, day, game, won, score, attempts, duration) VALUES (?, ?, 'wordle', ?, ?, ?, ?)",
            [$userId, $day, $won ? 1 : 0, $out['score'], $out['attempts'], $out['duration']]
        );
        recordGameResult($userId, 'wordle', $won, $out['score'], $out['duration']);
        return $out;
    });

    if ($out['finished']) {
        $out['achievements'] = checkAchievements($userId, ['event' => 'score', 'game' => 'wordle', 'won' => $out['won'], 'attempts' => $out['attempts']]);
        $out['daily'] = [
            'rank' => dailyRank('wordle', $userId, $out['won'], $out['attempts'], $out['duration'], $day),
            'players' => dailyParticipants($day),
            'streak' => dailyStreak($userId),
        ];
    }
    return $out;
}
