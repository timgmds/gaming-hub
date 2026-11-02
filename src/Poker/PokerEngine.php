<?php
/**
 * Moteur de Poker Texas Hold'em (No Limit) — v3
 *
 * - Tours d'enchères corrects (la grosse blinde a la parole, un "parole"
 *   ne termine plus le tour à lui seul, relance minimale respectée)
 * - Side pots pour les tapis
 * - Timer de 30 s par joueur, action auto si absent
 * - Bots qui jouent selon la force de leur main, avec un délai naturel
 * - Main suivante distribuée automatiquement
 * - Statistiques enregistrées (classement Poker)
 *
 * Toutes les méthodes publiques (sauf state()) doivent être appelées dans une
 * transaction APRÈS load(), qui verrouille la table (SELECT … FOR UPDATE) :
 * deux joueurs qui agissent en même temps ne peuvent plus corrompre la partie.
 */

require_once __DIR__ . '/HandEvaluator.php';

class PokerException extends RuntimeException
{
}

class PokerEngine
{
    public const MAX_SEATS = 6;
    public const TURN_TIMEOUT = 30;        // secondes pour jouer
    public const OFFLINE_AFTER = 15;       // secondes sans ping = joueur absent
    public const BOT_DELAY_MS = 1200;      // temps de "réflexion" des bots
    public const NEXT_HAND_DELAY = 7;      // secondes entre deux mains

    private const BETTING_STREETS = ['preflop', 'flop', 'turn', 'river'];
    private const BOT_NAMES = ['Robert', 'Ginette', 'Marcel', 'Josiane', 'Gégé', 'Huguette', 'Bernard', 'Lulu'];

    /** Mode test : les bots jouent et les mains s'enchaînent sans délai */
    public bool $instant = false;

    private Database $db;
    private int $tableId;
    private array $table = [];
    /** @var array<int, array> joueurs indexés par siège */
    private array $players = [];

    public function __construct(Database $db, int $tableId)
    {
        $this->db = $db;
        $this->tableId = $tableId;
    }

    // =====================================================================
    // Chargement / persistance
    // =====================================================================

    /** Verrouille et charge la table. Renvoie false si elle n'existe pas. */
    public function load(bool $lock = true): bool
    {
        $table = $this->db->fetch(
            'SELECT * FROM poker_tables WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$this->tableId]
        );
        if (!$table) {
            return false;
        }
        $table['board_cards'] = json_decode($table['board_cards'] ?? '[]', true) ?: [];
        $table['deck'] = json_decode($table['deck'] ?? '[]', true) ?: [];
        $this->table = $table;
        $this->reloadPlayers();
        return true;
    }

    private function reloadPlayers(): void
    {
        $rows = $this->db->fetchAll(
            'SELECT pp.*, u.username,
                    TIMESTAMPDIFF(SECOND, pp.last_ping, NOW()) AS ping_age
             FROM poker_players pp
             LEFT JOIN users u ON u.id = pp.user_id
             WHERE pp.table_id = ?
             ORDER BY pp.position',
            [$this->tableId]
        );
        $this->players = [];
        foreach ($rows as $row) {
            $row['hand'] = json_decode($row['hand'] ?? '[]', true) ?: [];
            $row['name'] = $row['is_bot'] ? '🤖 ' . $row['bot_name'] : ($row['username'] ?? 'Joueur');
            $this->players[(int) $row['position']] = $row;
        }
    }

    private function updateTable(array $changes): void
    {
        $sets = [];
        $params = [];
        foreach ($changes as $column => $value) {
            $this->table[$column] = $value;
            if (is_array($value)) {
                $value = json_encode(array_values($value));
            }
            $sets[] = "`$column` = ?";
            $params[] = $value;
        }
        $params[] = $this->tableId;
        $this->db->execute('UPDATE poker_tables SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    private function updatePlayer(int $pos, array $changes): void
    {
        $sets = [];
        $params = [];
        foreach ($changes as $column => $value) {
            $this->players[$pos][$column] = $value;
            if (is_array($value)) {
                $value = json_encode(array_values($value));
            }
            $sets[] = "`$column` = ?";
            $params[] = $value;
        }
        $params[] = $this->players[$pos]['id'];
        $this->db->execute('UPDATE poker_players SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    private static function nowMs(): int
    {
        return (int) round(microtime(true) * 1000);
    }

    // =====================================================================
    // Infos
    // =====================================================================

    public function exists(): bool
    {
        return !empty($this->table);
    }

    public function isHost(int $userId): bool
    {
        return (int) $this->table['host_id'] === $userId;
    }

    public function seatOf(int $userId): ?int
    {
        foreach ($this->players as $pos => $p) {
            if (!$p['is_bot'] && (int) $p['user_id'] === $userId) {
                return $pos;
            }
        }
        return null;
    }

    private function isBetting(): bool
    {
        return in_array($this->table['current_state'], self::BETTING_STREETS, true);
    }

    private function inHand(array $p): bool
    {
        return in_array($p['status'], ['playing', 'allin', 'folded'], true);
    }

    private function isContender(array $p): bool
    {
        return $p['status'] === 'playing' || $p['status'] === 'allin';
    }

    private function contenders(): array
    {
        return array_filter($this->players, [$this, 'isContender']);
    }

    private function isOnline(array $p): bool
    {
        return $p['is_bot'] || ((int) $p['ping_age'] <= self::OFFLINE_AFTER && !$p['left_table']);
    }

    private function pot(): int
    {
        return (int) array_sum(array_column($this->players, 'total_bet'));
    }

    /** Sièges à partir du siège suivant $pos, dans le sens des aiguilles d'une montre */
    private function seatsAfter(int $pos): array
    {
        $order = [];
        for ($i = 1; $i <= self::MAX_SEATS; $i++) {
            $seat = (($pos + $i) % self::MAX_SEATS + self::MAX_SEATS) % self::MAX_SEATS;
            if (isset($this->players[$seat])) {
                $order[] = $seat;
            }
        }
        return $order;
    }

    private function nextSeatWhere(int $pos, callable $predicate): ?int
    {
        foreach ($this->seatsAfter($pos) as $seat) {
            if ($predicate($this->players[$seat])) {
                return $seat;
            }
        }
        return null;
    }

    // =====================================================================
    // Gestion des sièges
    // =====================================================================

    public function join(int $userId): void
    {
        $seat = $this->seatOf($userId);
        if ($seat !== null) {
            if ($this->players[$seat]['left_table']) {
                $this->updatePlayer($seat, ['left_table' => 0]);
            }
            $this->db->execute('UPDATE poker_players SET last_ping = NOW() WHERE id = ?', [$this->players[$seat]['id']]);
            return;
        }

        $free = $this->freeSeat();
        if ($free === null) {
            throw new PokerException('La table est pleine.');
        }
        $this->db->insert(
            "INSERT INTO poker_players (table_id, user_id, position, chips, status, last_ping)
             VALUES (?, ?, ?, ?, 'waiting', NOW())",
            [$this->tableId, $userId, $free, $this->table['starting_chips']]
        );
        $this->reloadPlayers();
    }

    private function freeSeat(): ?int
    {
        $max = min(self::MAX_SEATS, (int) $this->table['max_players']);
        for ($i = 0; $i < $max; $i++) {
            if (!isset($this->players[$i])) {
                return $i;
            }
        }
        return null;
    }

    public function addBot(int $byUser): void
    {
        $this->requireHost($byUser);
        $free = $this->freeSeat();
        if ($free === null) {
            throw new PokerException('La table est pleine.');
        }
        $used = array_column($this->players, 'bot_name');
        $names = array_values(array_diff(self::BOT_NAMES, $used)) ?: self::BOT_NAMES;
        $name = $names[random_int(0, count($names) - 1)];

        $this->db->insert(
            "INSERT INTO poker_players (table_id, user_id, bot_name, is_bot, position, chips, status)
             VALUES (?, NULL, ?, 1, ?, ?, 'waiting')",
            [$this->tableId, $name, $free, $this->table['starting_chips']]
        );
        $this->reloadPlayers();
    }

    public function kickBot(int $byUser, int $pos): void
    {
        $this->requireHost($byUser);
        if (!isset($this->players[$pos]) || !$this->players[$pos]['is_bot']) {
            throw new PokerException('Aucun bot à cette place.');
        }
        $this->removeSeat($pos);
    }

    /**
     * Le joueur quitte la table. Renvoie true si la table a été supprimée
     * (plus aucun humain assis).
     */
    public function leave(int $userId): bool
    {
        $seat = $this->seatOf($userId);
        if ($seat !== null) {
            $this->removeSeat($seat);
        }

        $humans = array_filter($this->players, function ($p) {
            return !$p['is_bot'] && !$p['left_table'];
        });
        if (!$humans) {
            $this->db->execute('DELETE FROM poker_tables WHERE id = ?', [$this->tableId]);
            $this->table = [];
            return true;
        }

        // L'hôte part : on passe la main à un autre humain
        if ($this->isHost($userId)) {
            $newHost = reset($humans);
            $this->updateTable(['host_id' => (int) $newHost['user_id']]);
        }
        return false;
    }

    /** Libère un siège ; si le joueur est dans la main, il se couche et part à la fin */
    private function removeSeat(int $pos): void
    {
        $p = $this->players[$pos];
        if ($this->isBetting() && $this->inHand($p)) {
            if ($p['status'] === 'playing') {
                if ((int) $this->table['turn_pos'] === $pos) {
                    $this->updatePlayer($pos, ['left_table' => 1]);
                    $this->applyAction($pos, 'fold');
                    return;
                }
                $this->updatePlayer($pos, ['status' => 'folded', 'last_action' => 'Quitte la table']);
                if (count($this->contenders()) === 1) {
                    $this->awardUncontested();
                }
            }
            // Ligne conservée jusqu'à la fin de la main (ses jetons misés restent dans le pot)
            $this->updatePlayer($pos, ['left_table' => 1]);
            return;
        }

        $this->db->execute('DELETE FROM poker_players WHERE id = ?', [$p['id']]);
        unset($this->players[$pos]);
    }

    public function rebuy(int $userId): void
    {
        $seat = $this->seatOf($userId);
        if ($seat === null) {
            throw new PokerException("Vous n'êtes pas assis à cette table.");
        }
        $p = $this->players[$seat];
        if ($p['chips'] > 0) {
            throw new PokerException('Vous avez encore des jetons.');
        }
        if ($this->isBetting() && $this->inHand($p)) {
            throw new PokerException('Attendez la fin de la main.');
        }
        $this->updatePlayer($seat, ['chips' => (int) $this->table['starting_chips'], 'status' => 'waiting']);
    }

    public function chat(int $userId, string $message): void
    {
        $message = trim(preg_replace('/\s+/u', ' ', $message));
        if ($message === '') {
            return;
        }
        $this->db->insert(
            'INSERT INTO poker_chat (table_id, user_id, message) VALUES (?, ?, ?)',
            [$this->tableId, $userId, mb_substr($message, 0, 200)]
        );
    }

    public function ping(int $userId): void
    {
        $seat = $this->seatOf($userId);
        if ($seat !== null) {
            $this->db->execute('UPDATE poker_players SET last_ping = NOW() WHERE id = ?', [$this->players[$seat]['id']]);
            $this->players[$seat]['ping_age'] = 0;
        }
    }

    private function requireHost(int $userId): void
    {
        if (!$this->isHost($userId)) {
            throw new PokerException("Seul l'hôte de la table peut faire ça.");
        }
    }

    // =====================================================================
    // Déroulement d'une main
    // =====================================================================

    /** Lancement manuel par l'hôte (première main, ou sans attendre le délai) */
    public function start(int $byUser): void
    {
        $this->requireHost($byUser);
        if ($this->isBetting()) {
            throw new PokerException('Une main est déjà en cours.');
        }
        if (!$this->startHand()) {
            throw new PokerException('Il faut au moins 2 joueurs présents avec des jetons.');
        }
    }

    private function startHand(): bool
    {
        // Les joueurs partis pendant la main précédente libèrent leur siège
        foreach ($this->players as $pos => $p) {
            if ($p['left_table']) {
                $this->db->execute('DELETE FROM poker_players WHERE id = ?', [$p['id']]);
                unset($this->players[$pos]);
            }
        }

        $dealtIn = [];
        foreach ($this->players as $pos => $p) {
            $eligible = $p['chips'] > 0 && $this->isOnline($p);
            $status = $p['chips'] <= 0 ? 'out' : ($eligible ? 'playing' : 'waiting');
            $this->updatePlayer($pos, [
                'status' => $status, 'bet' => 0, 'total_bet' => 0, 'hand' => [],
                'has_acted' => 0, 'last_action' => '', 'won_amount' => 0,
            ]);
            if ($eligible) {
                $dealtIn[] = $pos;
            }
        }

        if (count($dealtIn) < 2) {
            $this->updateTable([
                'current_state' => 'waiting', 'board_cards' => [], 'deck' => [],
                'current_bet' => 0, 'turn_pos' => -1,
                'winner_msg' => 'En attente de joueurs…',
            ]);
            return false;
        }

        $isPlaying = function ($p) {
            return $p['status'] === 'playing';
        };
        $dealer = $this->nextSeatWhere((int) $this->table['dealer_pos'], $isPlaying);

        // En tête-à-tête, le donneur est petite blinde et parle en premier avant le flop
        if (count($dealtIn) === 2) {
            $sb = $dealer;
            $bb = $this->nextSeatWhere($sb, $isPlaying);
        } else {
            $sb = $this->nextSeatWhere($dealer, $isPlaying);
            $bb = $this->nextSeatWhere($sb, $isPlaying);
        }

        $deck = HandEvaluator::newDeck();
        foreach ($this->seatsAfter($dealer) as $seat) {
            if ($this->players[$seat]['status'] === 'playing') {
                $this->updatePlayer($seat, ['hand' => [array_pop($deck), array_pop($deck)]]);
            }
        }

        $this->updateTable([
            'current_state' => 'preflop',
            'hand_number' => (int) $this->table['hand_number'] + 1,
            'board_cards' => [],
            'deck' => $deck,
            'current_bet' => (int) $this->table['big_blind'],
            'min_raise' => (int) $this->table['big_blind'],
            'dealer_pos' => $dealer,
            'winner_msg' => '',
            'hand_ended_ms' => 0,
        ]);

        $this->putChips($sb, (int) $this->table['small_blind'], 'Petite blinde');
        $this->putChips($bb, (int) $this->table['big_blind'], 'Grosse blinde');

        // Premier à parler : le joueur après la grosse blinde
        $this->moveTurnAfter($bb);
        return true;
    }

    /** Déplace des jetons du tapis du joueur vers sa mise (plafonné à son tapis) */
    private function putChips(int $pos, int $amount, string $label): int
    {
        $p = $this->players[$pos];
        $amount = max(0, min($amount, (int) $p['chips']));
        $chips = $p['chips'] - $amount;
        $this->updatePlayer($pos, [
            'chips' => $chips,
            'bet' => $p['bet'] + $amount,
            'total_bet' => $p['total_bet'] + $amount,
            'status' => $chips === 0 && $p['status'] === 'playing' ? 'allin' : $p['status'],
            'last_action' => $chips === 0 ? 'Tapis !' : $label,
        ]);
        return $amount;
    }

    /**
     * Action d'un joueur humain.
     * $move : fold | check | call | raise | allin — $amount : montant total de la mise après relance
     */
    public function act(int $userId, string $move, int $amount = 0): void
    {
        $seat = $this->seatOf($userId);
        if ($seat === null) {
            throw new PokerException("Vous n'êtes pas assis à cette table.");
        }
        if (!$this->isBetting() || (int) $this->table['turn_pos'] !== $seat) {
            throw new PokerException("Ce n'est pas votre tour.");
        }
        $this->applyAction($seat, $move, $amount);
    }

    private function applyAction(int $pos, string $move, int $raiseTo = 0): void
    {
        $p = $this->players[$pos];
        if ($p['status'] !== 'playing') {
            throw new PokerException('Vous ne pouvez plus agir dans cette main.');
        }

        $currentBet = (int) $this->table['current_bet'];
        $toCall = max(0, $currentBet - $p['bet']);
        $maxTo = $p['bet'] + $p['chips'];

        if ($move === 'allin') {
            $move = 'raise';
            $raiseTo = $maxTo;
        }
        if ($move === 'call' && $toCall === 0) {
            $move = 'check';
        }

        switch ($move) {
            case 'fold':
                $this->updatePlayer($pos, ['status' => 'folded', 'last_action' => 'Passe']);
                break;

            case 'check':
                if ($toCall > 0) {
                    throw new PokerException("Impossible de checker : il faut suivre $toCall $ ou passer.");
                }
                $this->updatePlayer($pos, ['last_action' => 'Parole']);
                break;

            case 'call':
                $paid = $this->putChips($pos, $toCall, 'Suit');
                if ($this->players[$pos]['chips'] > 0) {
                    $this->updatePlayer($pos, ['last_action' => "Suit $paid $"]);
                }
                break;

            case 'raise':
                $raiseTo = min($raiseTo, $maxTo);
                if ($raiseTo <= $currentBet) {
                    // Tapis inférieur ou égal à la mise : c'est un suivi
                    $this->putChips($pos, $raiseTo - $p['bet'], 'Suit');
                    break;
                }
                $minTo = $currentBet + (int) $this->table['min_raise'];
                $isAllIn = $raiseTo === $maxTo;
                if ($raiseTo < $minTo && !$isAllIn) {
                    throw new PokerException("Relance minimum : $minTo $.");
                }

                $raiseSize = $raiseTo - $currentBet;
                $changes = ['current_bet' => $raiseTo];
                if ($raiseSize >= (int) $this->table['min_raise']) {
                    $changes['min_raise'] = $raiseSize;
                }
                $this->updateTable($changes);

                $label = $currentBet === 0 ? "Mise $raiseTo $" : "Relance à $raiseTo $";
                $this->putChips($pos, $raiseTo - $p['bet'], $label);

                // Tout le monde doit répondre à la relance
                foreach ($this->players as $seat => $other) {
                    if ($seat !== $pos && $other['status'] === 'playing' && $other['has_acted']) {
                        $this->updatePlayer($seat, ['has_acted' => 0]);
                    }
                }
                break;

            default:
                throw new PokerException('Action inconnue.');
        }

        $this->updatePlayer($pos, ['has_acted' => 1]);

        if (count($this->contenders()) === 1) {
            $this->awardUncontested();
            return;
        }
        $this->moveTurnAfter($pos);
    }

    private function needsToAct(array $p): bool
    {
        return $p['status'] === 'playing'
            && (!$p['has_acted'] || $p['bet'] < (int) $this->table['current_bet']);
    }

    /** Donne la parole au prochain joueur qui doit agir, sinon clôt le tour d'enchères */
    private function moveTurnAfter(int $pos): void
    {
        $next = $this->nextSeatWhere($pos, [$this, 'needsToAct']);

        // Si un seul joueur peut encore miser et qu'il a égalisé, inutile de le faire parler
        $canBet = array_filter($this->players, function ($p) {
            return $p['status'] === 'playing';
        });
        if ($next !== null && count($canBet) === 1 && $this->players[$next]['bet'] >= (int) $this->table['current_bet']) {
            $next = null;
        }

        if ($next === null) {
            $this->endBettingRound();
            return;
        }
        $this->updateTable(['turn_pos' => $next, 'turn_started_ms' => self::nowMs()]);
    }

    private function endBettingRound(): void
    {
        foreach ($this->players as $pos => $p) {
            $changes = ['bet' => 0, 'has_acted' => 0];
            if ($p['status'] === 'playing') {
                $changes['last_action'] = '';
            }
            $this->updatePlayer($pos, $changes);
        }

        $canBet = count(array_filter($this->players, function ($p) {
            return $p['status'] === 'playing';
        }));

        // Tout le monde (ou presque) est à tapis : on dévoile le tableau jusqu'au bout
        if ($this->table['current_state'] === 'river' || $canBet <= 1) {
            $this->dealBoardTo(5);
            $this->showdown();
            return;
        }

        $state = $this->table['current_state'];
        $next = ['preflop' => 'flop', 'flop' => 'turn', 'turn' => 'river'][$state];
        $this->dealBoardTo(['flop' => 3, 'turn' => 4, 'river' => 5][$next]);

        $this->updateTable([
            'current_state' => $next,
            'current_bet' => 0,
            'min_raise' => (int) $this->table['big_blind'],
        ]);
        $this->moveTurnAfter((int) $this->table['dealer_pos']);
    }

    private function dealBoardTo(int $count): void
    {
        $board = $this->table['board_cards'];
        $deck = $this->table['deck'];
        while (count($board) < $count && $deck) {
            if (in_array(count($board), [0, 3, 4], true)) {
                array_pop($deck); // carte brûlée
            }
            $board[] = array_pop($deck);
        }
        $this->updateTable(['board_cards' => $board, 'deck' => $deck]);
    }

    // =====================================================================
    // Fin de main
    // =====================================================================

    /** Tous les autres se sont couchés : le dernier ramasse tout, sans montrer ses cartes */
    private function awardUncontested(): void
    {
        $winnerPos = array_key_first($this->contenders());
        $pot = $this->pot();
        $winner = $this->players[$winnerPos];

        $this->updatePlayer($winnerPos, ['chips' => $winner['chips'] + $pot, 'won_amount' => $pot]);
        $this->finishHand('🏆 ' . $winner['name'] . " remporte $pot $ (tout le monde s'est couché)");
    }

    private function showdown(): void
    {
        $board = $this->table['board_cards'];
        $contenders = $this->contenders();

        $ranks = [];
        foreach ($contenders as $pos => $p) {
            $ranks[$pos] = HandEvaluator::evaluate(array_merge($p['hand'], $board));
        }

        // Ordre de distribution des jetons indivisibles : à partir de la gauche du donneur
        $order = array_values(array_filter(
            $this->seatsAfter((int) $this->table['dealer_pos']),
            function ($seat) use ($contenders) {
                return isset($contenders[$seat]);
            }
        ));

        // --- Side pots ---
        $levels = array_unique(array_map(function ($p) {
            return (int) $p['total_bet'];
        }, $contenders));
        sort($levels);

        $winnings = [];
        $messages = [];
        $distributed = 0;
        $previous = 0;
        foreach ($levels as $level) {
            if ($level <= $previous) {
                continue;
            }
            $potAmount = 0;
            foreach ($this->players as $p) {
                $potAmount += max(0, min((int) $p['total_bet'], $level) - $previous);
            }
            $eligible = array_filter($order, function ($seat) use ($contenders, $level) {
                return (int) $contenders[$seat]['total_bet'] >= $level;
            });
            $best = max(array_map(function ($seat) use ($ranks) {
                return $ranks[$seat]['score'];
            }, $eligible));
            $winners = array_values(array_filter($eligible, function ($seat) use ($ranks, $best) {
                return $ranks[$seat]['score'] === $best;
            }));

            $share = intdiv($potAmount, count($winners));
            $remainder = $potAmount - $share * count($winners);
            foreach ($winners as $i => $seat) {
                $winnings[$seat] = ($winnings[$seat] ?? 0) + $share + ($i < $remainder ? 1 : 0);
            }
            $distributed += $potAmount;
            $previous = $level;

            // Un seul joueur concerné = mise non suivie qui lui revient, pas un vrai pot
            if (count($eligible) === 1) {
                continue;
            }

            $names = implode(' & ', array_map(function ($seat) {
                return $this->players[$seat]['name'];
            }, $winners));
            $label = count($messages) === 0 ? 'le pot' : 'un pot annexe';
            $messages[] = "🏆 $names " . (count($winners) > 1 ? 'partagent' : 'remporte')
                . " $label de $potAmount $ — " . $ranks[$winners[0]]['name'];
        }

        // Sécurité : jetons orphelins (ne devrait pas arriver) → meilleure main
        $leftover = $this->pot() - $distributed;
        if ($leftover > 0) {
            $bestSeat = $order[0];
            foreach ($order as $seat) {
                if ($ranks[$seat]['score'] > $ranks[$bestSeat]['score']) {
                    $bestSeat = $seat;
                }
            }
            $winnings[$bestSeat] = ($winnings[$bestSeat] ?? 0) + $leftover;
        }

        foreach ($winnings as $seat => $amount) {
            $this->updatePlayer($seat, [
                'chips' => $this->players[$seat]['chips'] + $amount,
                'won_amount' => $amount,
            ]);
        }

        $this->finishHand(mb_substr(implode(' · ', $messages), 0, 250));
    }

    private function finishHand(string $message): void
    {
        $this->updateTable([
            'current_state' => 'showdown',
            'turn_pos' => -1,
            'current_bet' => 0,
            'winner_msg' => $message,
            'hand_ended_ms' => self::nowMs(),
        ]);
        $this->recordStats();
    }

    /** Classement Poker : 1 main jouée, victoire si on a gagné des jetons, meilleur score = plus gros pot */
    private function recordStats(): void
    {
        foreach ($this->players as $p) {
            if ($p['is_bot'] || !$this->inHand($p) || !$p['user_id']) {
                continue;
            }
            $won = (int) $p['won_amount'];
            recordGameResult((int) $p['user_id'], 'poker', $won > 0, $won, 0);
            checkAchievements((int) $p['user_id'], ['event' => 'poker', 'game' => 'poker', 'won' => $won > 0]); // notifie les nouveaux sceaux
        }
    }

    // =====================================================================
    // Horloge : bots, timeouts, main suivante (appelé à chaque synchro)
    // =====================================================================

    public function tick(): void
    {
        $now = self::nowMs();

        if ($this->isBetting()) {
            $pos = (int) $this->table['turn_pos'];
            if (!isset($this->players[$pos])) {
                $this->moveTurnAfter($pos);
                return;
            }
            $p = $this->players[$pos];
            $elapsed = $now - (int) $this->table['turn_started_ms'];

            if ($p['is_bot']) {
                if ($this->instant || $elapsed >= self::BOT_DELAY_MS) {
                    $this->botPlay($pos);
                }
            } elseif ($elapsed >= self::TURN_TIMEOUT * 1000 || !$this->isOnline($p)) {
                // Absent ou trop lent : parole si possible, sinon on se couche
                $canCheck = $p['bet'] >= (int) $this->table['current_bet'];
                $this->applyAction($pos, $canCheck ? 'check' : 'fold');
                $this->updatePlayer($pos, ['last_action' => $canCheck ? 'Parole (temps écoulé)' : 'Passe (temps écoulé)']);
            }
            return;
        }

        // Main suivante automatique, tant qu'au moins un humain est présent
        if ($this->table['current_state'] === 'showdown'
            && ($this->instant || $now - (int) $this->table['hand_ended_ms'] >= self::NEXT_HAND_DELAY * 1000)) {
            $humansOnline = array_filter($this->players, function ($p) {
                return !$p['is_bot'] && $this->isOnline($p);
            });
            if ($humansOnline) {
                $this->startHand();
            }
        }
    }

    // =====================================================================
    // Intelligence des bots
    // =====================================================================

    private function botPlay(int $pos): void
    {
        $p = $this->players[$pos];
        $board = $this->table['board_cards'];
        $currentBet = (int) $this->table['current_bet'];
        $toCall = max(0, $currentBet - $p['bet']);
        $pot = $this->pot();
        $bigBlind = (int) $this->table['big_blind'];

        $strength = $this->botStrength($p['hand'], $board);
        $strength += (random_int(-12, 12) / 100); // un peu d'imprévisibilité
        $bluff = random_int(1, 100) <= 7;

        $raiseTo = function (float $potFraction) use ($currentBet, $pot, $bigBlind, $p) {
            $size = max((int) $this->table['min_raise'], (int) (round($pot * $potFraction / $bigBlind) * $bigBlind));
            return min($currentBet + $size, $p['bet'] + $p['chips']);
        };

        if ($toCall === 0) {
            if ($strength > 0.72 || $bluff) {
                $this->applyAction($pos, 'raise', $raiseTo($strength > 0.9 ? 1.0 : 0.6));
            } else {
                $this->applyAction($pos, 'check');
            }
            return;
        }

        $potOdds = $toCall / max(1, $pot + $toCall);
        $commitment = $toCall / max(1, $p['chips']);

        if ($strength > 0.85 && random_int(1, 100) <= 65) {
            $this->applyAction($pos, 'raise', $raiseTo(0.8));
        } elseif ($strength > $potOdds + 0.2 && ($commitment < 0.5 || $strength > 0.6)) {
            $this->applyAction($pos, 'call');
        } elseif ($toCall <= $bigBlind && $strength > 0.3) {
            $this->applyAction($pos, 'call');
        } elseif ($bluff && $commitment < 0.2) {
            $this->applyAction($pos, 'call');
        } else {
            $this->applyAction($pos, 'fold');
        }
    }

    /** Force approximative de la main entre 0 et 1 */
    private function botStrength(array $hand, array $board): float
    {
        if (count($hand) < 2) {
            return 0.0;
        }
        $a = HandEvaluator::parse($hand[0]);
        $b = HandEvaluator::parse($hand[1]);

        if (!$board) {
            $high = max($a['v'], $b['v']);
            $low = min($a['v'], $b['v']);
            if ($a['v'] === $b['v']) {
                return 0.55 + $a['v'] / 40;             // paire servie
            }
            $s = ($high + $low) / 40;                   // cartes hautes
            if ($a['s'] === $b['s']) $s += 0.06;        // assorties
            if ($high - $low === 1) $s += 0.05;         // connectées
            if ($high === 14) $s += 0.08;               // un As
            return min(0.75, $s);
        }

        $eval = HandEvaluator::evaluate(array_merge($hand, $board));
        $base = [0.12, 0.45, 0.68, 0.78, 0.85, 0.88, 0.94, 0.98, 0.99, 1.0][$eval['category']];

        // Une paire formée avec le tableau seul ne vaut pas grand-chose
        $boardOnly = HandEvaluator::evaluate($board);
        if ($eval['category'] === $boardOnly['category'] && $eval['category'] <= HandEvaluator::TWO_PAIR) {
            $base = 0.2;
        }

        // Tirage couleur (4 cartes de la même couleur)
        if (count($board) < 5 && $eval['category'] < HandEvaluator::FLUSH) {
            $suits = array_count_values(array_map(function ($c) {
                return HandEvaluator::parse($c)['s'];
            }, array_merge($hand, $board)));
            if (max($suits) === 4) {
                $base = max($base, 0.5);
            }
        }
        return $base;
    }

    // =====================================================================
    // État envoyé au navigateur
    // =====================================================================

    public function state(int $viewerId): array
    {
        $t = $this->table;
        $now = self::nowMs();
        $state = $t['current_state'];
        $board = $t['board_cards'];
        $mySeat = $this->seatOf($viewerId);
        $reveal = $state === 'showdown' && count($this->contenders()) >= 2;

        $players = [];
        foreach ($this->players as $pos => $p) {
            $isMe = $pos === $mySeat;
            $cards = [];
            $handText = '';
            if ($p['hand'] && $this->inHand($p)) {
                if ($isMe || ($reveal && $this->isContender($p))) {
                    $cards = $p['hand'];
                    $handText = HandEvaluator::evaluate(array_merge($p['hand'], $board))['name'];
                } elseif ($p['status'] !== 'folded') {
                    $cards = ['back', 'back'];
                }
            }
            $players[] = [
                'position'    => $pos,
                'name'        => $p['name'],
                'is_bot'      => (bool) $p['is_bot'],
                'is_me'       => $isMe,
                'is_host'     => !$p['is_bot'] && (int) $p['user_id'] === (int) $t['host_id'],
                'chips'       => (int) $p['chips'],
                'bet'         => (int) $p['bet'],
                'status'      => $p['status'],
                'last_action' => $p['last_action'],
                'won_amount'  => (int) $p['won_amount'],
                'online'      => $this->isOnline($p),
                'cards'       => $cards,
                'hand_text'   => $handText,
            ];
        }

        $turnRemaining = null;
        if ($this->isBetting() && isset($this->players[(int) $t['turn_pos']]) && !$this->players[(int) $t['turn_pos']]['is_bot']) {
            $turnRemaining = max(0, self::TURN_TIMEOUT - intdiv($now - (int) $t['turn_started_ms'], 1000));
        }

        $me = null;
        if ($mySeat !== null) {
            $p = $this->players[$mySeat];
            $currentBet = (int) $t['current_bet'];
            $minRaiseTo = $currentBet + (int) $t['min_raise'];
            $maxTo = (int) ($p['bet'] + $p['chips']);
            $me = [
                'position'     => $mySeat,
                'my_turn'      => $this->isBetting() && (int) $t['turn_pos'] === $mySeat,
                'to_call'      => max(0, min($currentBet - (int) $p['bet'], (int) $p['chips'])),
                'can_check'    => (int) $p['bet'] >= $currentBet,
                'can_raise'    => $maxTo > $currentBet,
                'min_raise_to' => min($minRaiseTo, $maxTo),
                'max_raise_to' => $maxTo,
                'can_rebuy'    => (int) $p['chips'] === 0 && !($this->isBetting() && $this->inHand($p)),
            ];
        }

        $nextHandIn = null;
        if ($state === 'showdown') {
            $nextHandIn = max(0, self::NEXT_HAND_DELAY - intdiv($now - (int) $t['hand_ended_ms'], 1000));
        }

        return [
            'table' => [
                'id'             => (int) $t['id'],
                'name'           => $t['name'],
                'state'          => $state,
                'hand_number'    => (int) $t['hand_number'],
                'board'          => $board,
                'pot'            => $this->pot(),
                'current_bet'    => (int) $t['current_bet'],
                'small_blind'    => (int) $t['small_blind'],
                'big_blind'      => (int) $t['big_blind'],
                'dealer'         => (int) $t['dealer_pos'],
                'turn_pos'       => (int) $t['turn_pos'],
                'turn_remaining' => $turnRemaining,
                'turn_timeout'   => self::TURN_TIMEOUT,
                'next_hand_in'   => $nextHandIn,
                'winner_msg'     => $t['winner_msg'],
                'is_host'        => $this->isHost($viewerId),
                'free_seats'     => $this->freeSeat() !== null,
            ],
            'players' => $players,
            'me' => $me,
        ];
    }
}
