<?php
/**
 * Sauvegarde universelle des parties solo.
 *   POST {game, score, won, duration, attempts?, daily?}
 * Réponse : {success, achievements: [...nouveaux sceaux], daily?: {...}}
 * Le score est calculé par le navigateur : il passe par les garde-fous de scoreCheck() (src/games.php).
 * Exception : le Wordle du jour, joué essai par essai contre le serveur (api/daily.php), est refusé ici.
 */

require dirname(__DIR__, 2) . '/src/api.php';

apiBoot();
apiRequirePost();
apiReleaseSession();

$in = apiInput();
$gameType = (string) ($in['game'] ?? '');
$game = gameInfo($gameType);

// Le poker calcule ses scores côté serveur : on refuse les scores envoyés par le navigateur
if (!$game || !empty($game['server_only'])) {
    apiFail('Jeu non reconnu.');
}

$userId = getUserId();
$score = (int) ($in['score'] ?? 0);
$duration = (int) ($in['duration'] ?? 0);
$attempts = (int) ($in['attempts'] ?? 0);
$won = !empty($in['won']);
$isDaily = !empty($in['daily']);

// Le mot du jour est évalué par le serveur essai par essai (api/daily.php) : aucun résultat envoyé par le navigateur
if ($isDaily && !empty(dailyGames()[$gameType]['server'])) {
    apiFail('Le défi du jour de ce jeu est vérifié par le serveur, essai par essai.', 403);
}

// Garde-fous basiques contre les scores farfelus
if ($score < 0 || $score > 10000000 || $duration < 0 || $duration > 86400 || $attempts < 0 || $attempts > 50) {
    apiFail('Score invalide.');
}

// Rythme : pas plus de 20 parties par minute, et on ne termine pas une partie de N secondes
// moins de N secondes après la précédente du même jeu (5 s de marge)
$db = getDB();
if ((int) $db->value('SELECT COUNT(*) FROM score_history WHERE user_id = ? AND created_at > NOW() - INTERVAL 60 SECOND', [$userId]) >= 20) {
    apiFail('Doucement, moussaillon : trop de parties enregistrées à la suite.', 429);
}
$since = $db->value('SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM score_history WHERE user_id = ? AND game_type = ?', [$userId, $gameType]);
if ($since !== null && (int) $since < $duration - 5) {
    apiFail('Partie trop rapide après la précédente.', 429);
}

// Score ramené au maximum vraisemblable pour la durée, victoire impossible refusée
[$score, $error] = scoreCheck($game, $score, $won, $duration, $attempts);
if ($error !== null) {
    apiFail($error);
}
if (!$won && isset($game['limits']['max_attempts'])) {
    $attempts = $game['limits']['max_attempts'] + 1; // Wordle perdu : toujours classé après les victoires
}

$daily = null;
if ($isDaily) {
    if (!isset(dailyGames()[$gameType])) {
        apiFail("Ce jeu n'a pas de défi du jour.");
    }
    $inserted = getDB()->execute(
        'INSERT IGNORE INTO daily_results (user_id, day, game, won, score, attempts, duration) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$userId, dailyDay(), $gameType, $won ? 1 : 0, $score, $attempts, $duration]
    );
    if ($inserted === 0) {
        apiFail("Tu as déjà relevé ce défi aujourd'hui. Reviens demain !");
    }
    $daily = [
        'rank' => dailyRank($gameType, $userId, $won, $attempts, $duration),
        'players' => dailyParticipants(),
        'streak' => dailyStreak($userId),
    ];
}

recordGameResult($userId, $gameType, $won, $score, $duration);
$achievements = checkAchievements($userId, ['event' => 'score', 'game' => $gameType, 'won' => $won, 'attempts' => $attempts]);

apiOk(['achievements' => $achievements, 'daily' => $daily]);
