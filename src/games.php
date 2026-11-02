<?php
/**
 * Catalogue des jeux + statistiques / classements.
 * C'est la source unique : accueil, classement, profil et API de score s'en servent.
 */

/**
 * ranking : colonne utilisée pour le classement (best_score ou won)
 * page    : slug de la route qui lance le jeu
 * limits  : garde-fous des scores solo envoyés par le navigateur (voir scoreCheck()), calqués sur le
 *           barème de chaque jeu JS. max = score maximal ; decay/floor = score ≤ max(floor, max − decay × durée) ;
 *           rate = points par seconde au plus ; min_win = durée minimale d'une victoire (s) ;
 *           loss_score = une défaite peut marquer des points ; won_score = score fixe d'une victoire ;
 *           attempt_score + max_attempts = score Wordle, (max_attempts + 1 − essais) × attempt_score.
 */
function gameRegistry(): array
{
    return [
        '2048' => [
            'name' => '2048', 'icon' => '🔢', 'category' => 'puzzle', 'page' => '2048',
            'desc' => "Fusionne les pièces jusqu'au trésor ultime : 2048.", 'art' => 'chest-closed',
            'ranking' => 'best_score', 'unit' => 'pts',
            'limits' => ['max' => 4000000, 'rate' => 800, 'min_win' => 45, 'loss_score' => true],
        ],
        'wordle' => [
            'name' => 'Wordle', 'icon' => '📝', 'category' => 'puzzle', 'page' => 'wordle',
            'desc' => 'Devine le mot caché en 6 essais.', 'art' => 'quill', 'daily' => true,
            'ranking' => 'won', 'unit' => 'victoires',
            'limits' => ['max' => 60, 'min_win' => 3, 'attempt_score' => 10, 'max_attempts' => 6],
        ],
        'sudoku' => [
            'name' => 'Sudoku', 'icon' => '🧩', 'category' => 'puzzle', 'page' => 'sudoku',
            'desc' => 'Chiffres et logique, sans boussole.', 'art' => 'token-book', 'daily' => true,
            'ranking' => 'best_score', 'unit' => 'pts',
            'limits' => ['max' => 3000, 'decay' => 1.5, 'floor' => 50, 'min_win' => 20],
        ],
        'demineur' => [
            'name' => 'Démineur', 'icon' => '💣', 'category' => 'puzzle', 'page' => 'demineur',
            'desc' => 'Fouille la cale sans réveiller la poudre.', 'art' => 'lantern', 'daily' => true,
            'ranking' => 'best_score', 'unit' => 'pts',
            'limits' => ['max' => 10000, 'decay' => 2, 'floor' => 10, 'min_win' => 1],
        ],
        'puissance4' => [
            'name' => 'Puissance 4', 'icon' => '🔴', 'category' => 'strategy', 'page' => 'puissance4',
            'desc' => "Aligne 4 jetons contre l'IA ou un matelot.", 'art' => 'token-anchor',
            'ranking' => 'won', 'unit' => 'victoires',
            'limits' => ['max' => 500, 'won_score' => 500, 'min_win' => 4],
        ],
        'echecs' => [
            'name' => 'Échecs', 'icon' => '♟️', 'category' => 'strategy', 'page' => 'echecs',
            'desc' => "Affronte l'IA du capitaine, 3 niveaux.", 'art' => 'token-tower',
            'ranking' => 'won', 'unit' => 'victoires',
            'limits' => ['max' => 2000, 'decay' => 1, 'floor' => 100, 'min_win' => 5],
        ],
        'bataille' => [
            'name' => 'Bataille Navale', 'icon' => '🚢', 'category' => 'strategy', 'page' => 'bataille',
            'desc' => 'Coule la flotte ennemie avant la tienne.', 'art' => 'ship',
            'ranking' => 'won', 'unit' => 'victoires',
            'limits' => ['max' => 1000, 'won_score' => 1000, 'min_win' => 10],
        ],
        'poker' => [
            'name' => "Poker Texas Hold'em", 'icon' => '♠️', 'category' => 'online', 'page' => 'poker',
            'desc' => 'Ouvre ta table, ajoute des bots, bluffe !', 'art' => 'token-crown',
            'ranking' => 'best_score', 'unit' => '$ (plus gros pot)',
            'server_only' => true, // le score est calculé par le serveur, pas envoyé par le navigateur
        ],
    ];
}

function gameCategories(): array
{
    return [
        'puzzle'   => ['label' => 'Énigmes de la cale', 'hand' => 'pour les cerveaux bien huilés'],
        'strategy' => ['label' => 'Duels au large', 'hand' => "contre l'IA ou un matelot à côté de toi"],
        'online'   => ['label' => 'Abordages en ligne', 'hand' => 'de vrais pirates en face'],
    ];
}

function gameInfo(string $gameType): ?array
{
    return gameRegistry()[$gameType] ?? null;
}

/**
 * Garde-fous d'un score solo envoyé par le navigateur.
 * Renvoie [score retenu, erreur] : le score est ramené au maximum vraisemblable pour la durée annoncée
 * (sans message, pour ne jamais pénaliser un arrondi), une victoire impossible est refusée.
 */
function scoreCheck(array $game, int $score, bool $won, int $duration, int $attempts = 0): array
{
    $l = $game['limits'] ?? [];

    if ($won && $duration < ($l['min_win'] ?? 0)) {
        return [0, 'Victoire trop rapide pour être enregistrée.'];
    }
    if (!$won) {
        return [empty($l['loss_score']) ? 0 : min(max(0, $score), scoreCeiling($l, $duration)), null];
    }
    if (isset($l['won_score'])) {
        return [(int) $l['won_score'], null];
    }
    if (isset($l['attempt_score'])) {
        if ($attempts < 1 || $attempts > $l['max_attempts']) {
            return [0, 'Nombre d\'essais invalide.'];
        }
        return [($l['max_attempts'] + 1 - $attempts) * $l['attempt_score'], null];
    }
    return [min(max(0, $score), scoreCeiling($l, $duration)), null];
}

/** Score maximal vraisemblable pour une durée (1 s de marge pour les arrondis du chrono) */
function scoreCeiling(array $limits, int $duration): int
{
    $ceiling = $limits['max'] ?? PHP_INT_MAX;
    if (isset($limits['decay'])) {
        $ceiling = min($ceiling, (int) max($limits['floor'] ?? 0, $limits['max'] - $limits['decay'] * max(0, $duration - 1)));
    }
    if (isset($limits['rate'])) {
        $ceiling = min($ceiling, (int) ($limits['rate'] * ($duration + 1)));
    }
    return $ceiling;
}

/**
 * Enregistre le résultat d'une partie (stats cumulées + historique).
 * Remplace l'ancienne procédure stockée update_game_stats.
 */
function recordGameResult(int $userId, string $gameType, bool $won, int $score = 0, int $duration = 0): void
{
    $db = getDB();
    $score = max(0, $score);
    $duration = max(0, $duration);
    $wonInt = $won ? 1 : 0;

    $db->execute(
        'INSERT INTO game_stats (user_id, game_type, played, won, best_score, total_time)
         VALUES (?, ?, 1, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            played = played + 1,
            won = won + VALUES(won),
            best_score = GREATEST(best_score, VALUES(best_score)),
            total_time = total_time + VALUES(total_time)',
        [$userId, $gameType, $wonInt, $score, $duration]
    );

    $db->execute(
        'INSERT INTO score_history (user_id, game_type, score, won, duration) VALUES (?, ?, ?, ?, ?)',
        [$userId, $gameType, $score, $wonInt, $duration]
    );
}

function getUserStats(int $userId): array
{
    $rows = getDB()->fetchAll(
        'SELECT game_type, played, won, best_score, total_time FROM game_stats WHERE user_id = ?',
        [$userId]
    );

    $stats = [];
    foreach ($rows as $row) {
        $played = (int) $row['played'];
        $stats[$row['game_type']] = [
            'played'     => $played,
            'won'        => (int) $row['won'],
            'best_score' => (int) $row['best_score'],
            'total_time' => (int) $row['total_time'],
            'win_rate'   => $played > 0 ? round($row['won'] / $played * 100, 1) : 0,
        ];
    }
    return $stats;
}

function getLeaderboard(string $gameType, int $limit = 50): array
{
    $game = gameInfo($gameType);
    if (!$game) {
        return [];
    }
    // Colonne issue de notre propre catalogue (jamais de l'utilisateur)
    $order = $game['ranking'] === 'won' ? 'gs.won DESC, gs.best_score DESC' : 'gs.best_score DESC, gs.won DESC';
    $limit = max(1, min(100, $limit));

    return getDB()->fetchAll(
        "SELECT u.id, u.username, gs.played, gs.won, gs.best_score,
                CASE WHEN gs.played > 0 THEN ROUND(gs.won / gs.played * 100, 1) ELSE 0 END AS win_rate
         FROM game_stats gs
         JOIN users u ON u.id = gs.user_id
         WHERE gs.game_type = ? AND gs.played > 0
         ORDER BY $order, gs.played ASC
         LIMIT $limit",
        [$gameType]
    );
}

/** Règles affichées dans la fenêtre « ? » de chaque jeu (HTML statique) */
function gameRules(string $slug): string
{
    $rules = [
        '2048' => '<h2>2048</h2>
            <h3>But</h3><p>Fusionner les pièces identiques jusqu\'à obtenir la tuile <b>2048</b>.</p>
            <h3>Comment jouer</h3><ul><li>Flèches du clavier ou glissement du doigt pour pousser toutes les tuiles.</li>
            <li>Deux tuiles identiques qui se touchent fusionnent et rapportent leur valeur en points.</li>
            <li>La partie s\'arrête quand plus aucun mouvement n\'est possible.</li></ul>',
        'wordle' => '<h2>Wordle</h2>
            <h3>But</h3><p>Trouver le mot caché de 5 lettres en 6 essais maximum.</p>
            <h3>Les couleurs</h3><ul><li><b>Vert</b> : bonne lettre, bonne place.</li>
            <li><b>Doré</b> : la lettre est dans le mot, mais ailleurs.</li><li><b>Gris</b> : la lettre n\'y est pas.</li></ul>
            <h3>Défi du jour</h3><p>Le même mot pour tout le monde, un seul essai par jour. Classement au nombre d\'essais.</p>',
        'sudoku' => '<h2>Sudoku</h2>
            <h3>But</h3><p>Remplir la grille pour que chaque ligne, chaque colonne et chaque carré 3×3 contienne les chiffres de 1 à 9 une seule fois.</p>
            <h3>Astuces</h3><ul><li>Clique une case puis un chiffre (clavier ou pavé).</li><li>Moins d\'erreurs et plus de vitesse = plus de points.</li></ul>
            <h3>Défi du jour</h3><p>Grille commune de niveau moyen, classement au chrono.</p>',
        'demineur' => '<h2>Démineur</h2>
            <h3>But</h3><p>Ouvrir toutes les cases sans tomber sur un baril de poudre.</p>
            <h3>Comment jouer</h3><ul><li>Clic gauche : fouiller une case. Le chiffre indique le nombre de barils autour.</li>
            <li>Clic droit (ou bouton drapeau sur mobile) : marquer un baril.</li></ul>
            <h3>Défi du jour</h3><p>Cale commune de niveau intermédiaire, classement au chrono.</p>',
        'puissance4' => '<h2>Puissance 4</h2>
            <h3>But</h3><p>Aligner 4 jetons de ta couleur : horizontalement, verticalement ou en diagonale.</p>
            <h3>Modes</h3><ul><li><b>Contre l\'IA</b> : trois niveaux, du mousse au capitaine.</li><li><b>À deux</b> sur le même écran.</li>
            <li><b>En ligne</b> : partie publique ou code privé, classée ELO.</li></ul>',
        'echecs' => '<h2>Échecs</h2>
            <h3>But</h3><p>Mettre le roi adverse échec et mat.</p>
            <h3>Modes</h3><ul><li><b>Contre l\'IA</b> : trois niveaux de réflexion.</li>
            <li><b>En ligne</b> : couleurs tirées au sort, coups vérifiés par le serveur, classement ELO.</li></ul>
            <h3>Nulles</h3><p>Pat, matériel insuffisant, triple répétition, règle des 50 coups ou accord des deux joueurs.</p>',
        'bataille' => '<h2>Bataille navale</h2>
            <h3>But</h3><p>Couler toute la flotte ennemie avant qu\'elle ne coule la tienne.</p>
            <h3>Comment jouer</h3><ul><li>Place ta flotte (ou laisse le hasard le faire).</li>
            <li>Tire sur la grille ennemie : <b>plouf</b> à l\'eau, <b>touché</b> en rouge, <b>coulé</b> quand tout le navire est détruit.</li></ul>',
        'poker' => '<h2>Texas Hold\'em</h2>
            <h3>But</h3><p>Rafler les jetons avec la meilleure main de 5 cartes (tes 2 cartes + les 5 du tableau).</p>
            <h3>Déroulement</h3><ul><li>Blindes, puis 4 tours d\'enchères : préflop, flop (3 cartes), turn, river.</li>
            <li>Parole, mise, relance (au moins la dernière relance), tapis.</li>
            <li>30 secondes pour jouer, sinon le serveur passe ou couche pour toi.</li></ul>
            <h3>Mains, de la plus forte à la plus faible</h3><p>Quinte flush, carré, full, couleur, suite, brelan, deux paires, paire, carte haute.</p>',
    ];
    return $rules[$slug] ?? '<p>Pas de règles particulières : amuse-toi bien !</p>';
}
