<?php
/**
 * Défi du jour évalué par le serveur (le Wordle) : le mot reste ici, le navigateur ne reçoit que les couleurs
 * de ses essais, et le mot une fois sa partie finie. Logique dans src/daily.php.
 *   POST ?action=start               → ouvre ou reprend la partie (le chrono part à la première ouverture)
 *                                      {day, guesses: [{word, colors}], finished, won, attempts, word?}
 *   POST ?action=guess {word, day}   → {row, colors, finished, won, attempts, word?, score?, duration?, daily?, achievements?}
 */

require dirname(__DIR__, 2) . '/src/api.php';

apiBoot();
apiRequirePost();
apiReleaseSession(); // rien n'est écrit dans la session

$userId = getUserId();
$action = $_GET['action'] ?? '';
$in = apiInput();

if ($action === 'start') {
    apiOk(dailyWordleStart($userId));
}

if ($action === 'guess') {
    // Page ouverte avant minuit : sans ce contrôle, l'essai partirait sur le mot du lendemain
    $day = dailyDay();
    if (($in['day'] ?? '') !== $day) {
        apiFail('Le défi a changé à minuit : recharge la page.', 409);
    }
    apiOk(dailyWordleGuess($userId, (string) ($in['word'] ?? ''), $day));
}

apiFail('Action inconnue.', 404);
