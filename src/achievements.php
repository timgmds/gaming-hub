<?php
/**
 * Sceaux (succès). Les définitions vivent ici ; la table `achievements`
 * est synchronisée automatiquement (colonne `code`).
 *
 *   $nouveaux = checkAchievements($userId, ['event' => 'score', 'game' => 'wordle', 'attempts' => 3]);
 */

function achievementDefinitions(): array
{
    $stat = fn (string $game, string $col, int $min) => fn (array $c) => ($c['stats'][$game][$col] ?? 0) >= $min;

    return [
        'first_game'   => ['Premier abordage', 'Jouer ta toute première partie.', 'anchor',
                           fn ($c) => array_sum(array_column($c['stats'], 'played')) >= 1],
        'first_win'    => ['Premier butin', 'Remporter une partie, peu importe le jeu.', 'key',
                           fn ($c) => array_sum(array_column($c['stats'], 'won')) >= 1],
        'voyager'      => ['Grand voyageur', 'Jouer à chacun des 8 jeux du port.', 'compass',
                           fn ($c) => count(array_filter($c['stats'], fn ($s) => $s['played'] > 0)) >= 8],
        'veteran'      => ['Vieux loup de mer', 'Jouer 100 parties.', 'satchel',
                           fn ($c) => array_sum(array_column($c['stats'], 'played')) >= 100],
        'treasure'     => ['Trésor ultime', 'Atteindre la tuile 2048.', 'chest-open', $stat('2048', 'won', 1)],
        'quill'        => ["Plume d'or", 'Trouver un Wordle en 3 essais ou moins.', 'quill',
                           fn ($c) => ($c['ctx']['game'] ?? '') === 'wordle' && !empty($c['ctx']['won']) && ($c['ctx']['attempts'] ?? 9) <= 3],
        'scholar'      => ['Rat de bibliothèque', 'Résoudre 5 Sudoku.', 'token-book', $stat('sudoku', 'won', 5)],
        'lynx'         => ['Œil de lynx', 'Déminer 5 cales sans exploser.', 'lantern', $stat('demineur', 'won', 5)],
        'checkmate'    => ['Échec au capitaine', "Battre l'IA aux échecs.", 'token-tower', $stat('echecs', 'won', 1)],
        'wall'         => ['Mur de jetons', 'Gagner 10 parties de Puissance 4.', 'token-anchor', $stat('puissance4', 'won', 10)],
        'terror'       => ['Terreur des mers', 'Gagner 3 batailles navales.', 'ship', $stat('bataille', 'won', 3)],
        'king'         => ['Roi du tripot', 'Rafler un pot de 2 000 $ au poker.', 'token-crown', $stat('poker', 'best_score', 2000)],
        'duelist'      => ['Premier duel', 'Gagner un duel en ligne contre un vrai joueur.', 'medal',
                           fn ($c) => (int) $c['online_wins'] >= 1],
        'lighthouse'   => ['Phare du classement', 'Atteindre 1 400 d\'ELO en ligne.', 'token-lighthouse',
                           fn ($c) => (int) $c['best_elo'] >= 1400],
        'crew'         => ['Équipage formé', 'Compter 3 matelots dans ton équipage.', 'wax-seal',
                           fn ($c) => (int) $c['friends'] >= 3],
        'assiduous'    => ['Marin assidu', 'Relever le défi du jour 3 jours de suite.', 'bottle',
                           fn ($c) => (int) $c['daily_streak'] >= 3],
        'grand_slam'   => ['Grand chelem', 'Réussir les 3 défis du même jour.', 'chest-closed',
                           fn ($c) => (int) $c['daily_today_won'] >= 3],
    ];
}

/** Crée / met à jour les lignes de la table achievements (une fois par requête) */
function syncAchievementRows(): array
{
    static $ids = null;
    if ($ids !== null) {
        return $ids;
    }
    $db = getDB();
    $ids = [];
    foreach ($db->fetchAll('SELECT id, code FROM achievements WHERE code IS NOT NULL') as $row) {
        $ids[$row['code']] = (int) $row['id'];
    }
    foreach (achievementDefinitions() as $code => [$name, $desc, $art]) {
        if (!isset($ids[$code])) {
            $ids[$code] = $db->insert(
                'INSERT INTO achievements (code, name, description, game_type, icon_url) VALUES (?, ?, ?, ?, ?)',
                [$code, $name, $desc, 'global', $art]
            );
        }
    }
    return $ids;
}

/** Sceaux d'un joueur : [code => ['name','desc','art','unlocked_at'|null]] */
function userAchievements(int $userId): array
{
    $ids = syncAchievementRows();
    $unlocked = [];
    foreach (getDB()->fetchAll(
        'SELECT a.code, ua.unlocked_at FROM user_achievements ua JOIN achievements a ON a.id = ua.achievement_id WHERE ua.user_id = ?',
        [$userId]
    ) as $row) {
        $unlocked[$row['code']] = $row['unlocked_at'];
    }
    $out = [];
    foreach (achievementDefinitions() as $code => [$name, $desc, $art]) {
        $out[$code] = ['name' => $name, 'desc' => $desc, 'art' => $art, 'unlocked_at' => $unlocked[$code] ?? null];
    }
    return $out;
}

/**
 * Vérifie et débloque les nouveaux sceaux.
 * Retourne la liste des sceaux obtenus à l'instant (pour un toast côté client).
 */
function checkAchievements(int $userId, array $ctx = []): array
{
    $db = getDB();
    $ids = syncAchievementRows();
    $have = array_flip(array_column($db->fetchAll(
        'SELECT a.code FROM user_achievements ua JOIN achievements a ON a.id = ua.achievement_id WHERE ua.user_id = ?',
        [$userId]
    ), 'code'));

    $defs = achievementDefinitions();
    if (count($have) >= count($defs)) {
        return [];
    }

    $context = [
        'ctx' => $ctx,
        'stats' => getUserStats($userId),
        'online_wins' => (int) $db->value(
            "SELECT COUNT(*) FROM match_history_multi WHERE winner_id = ? AND game_type IN ('echecs','puissance4')", [$userId]
        ),
        'best_elo' => (int) ($db->value('SELECT MAX(rating) FROM ratings WHERE user_id = ? AND games > 0', [$userId]) ?? 0),
        'friends' => (int) $db->value(
            "SELECT COUNT(*) FROM friendships WHERE (user_id1 = ? OR user_id2 = ?) AND status = 'accepted'", [$userId, $userId]
        ),
        'daily_streak' => dailyStreak($userId),
        'daily_today_won' => (int) $db->value(
            'SELECT COUNT(*) FROM daily_results WHERE user_id = ? AND day = ? AND won = 1', [$userId, dailyDay()]
        ),
    ];

    $new = [];
    foreach ($defs as $code => [$name, $desc, $art, $check]) {
        if (isset($have[$code]) || !$check($context)) {
            continue;
        }
        $inserted = $db->execute(
            'INSERT IGNORE INTO user_achievements (user_id, achievement_id) VALUES (?, ?)',
            [$userId, $ids[$code]]
        );
        if ($inserted > 0) {
            $new[] = ['code' => $code, 'name' => $name, 'desc' => $desc, 'art' => asset('assets/img/art/' . $art . '.webp')];
            notify($userId, 'achievement', ['name' => $name, 'code' => $code]);
        }
    }
    return $new;
}
