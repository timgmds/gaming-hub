<?php
/**
 * Règles des échecs côté serveur (validation des coups en ligne).
 *
 *   $game = Chess::fromFen(Chess::START);
 *   $game->play('e2e4');            // false si le coup est illégal
 *   $game->fen();  $game->status(); // 'playing' | 'checkmate' | 'stalemate' | 'draw50' | 'material'
 *
 * Cases : 0 = a1 … 7 = h1, 56 = a8 … 63 = h8.
 * Pièces : 'PNBRQK' (blancs) / 'pnbrqk' (noirs), '' = case vide.
 * Vérifié par perft (bin/chess-selftest.php).
 */

final class Chess
{
    public const START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    private const KNIGHT = [[1, 2], [2, 1], [2, -1], [1, -2], [-1, -2], [-2, -1], [-2, 1], [-1, 2]];
    private const KING = [[1, 0], [1, 1], [0, 1], [-1, 1], [-1, 0], [-1, -1], [0, -1], [1, -1]];
    private const ROOK_DIRS = [[1, 0], [-1, 0], [0, 1], [0, -1]];
    private const BISHOP_DIRS = [[1, 1], [1, -1], [-1, 1], [-1, -1]];

    /** @var string[] */
    public array $board = [];
    public string $turn = 'w';
    public string $castling = 'KQkq';
    public int $ep = -1;
    public int $halfmove = 0;
    public int $fullmove = 1;

    // ------------------------------------------------------------------
    // FEN
    // ------------------------------------------------------------------

    public static function fromFen(string $fen): self
    {
        $parts = preg_split('/\s+/', trim($fen));
        if (count($parts) < 4) {
            throw new InvalidArgumentException('FEN invalide');
        }
        $g = new self();
        $g->board = array_fill(0, 64, '');
        $rows = explode('/', $parts[0]);
        if (count($rows) !== 8) {
            throw new InvalidArgumentException('FEN invalide');
        }
        foreach ($rows as $i => $row) {
            $rank = 7 - $i;
            $file = 0;
            foreach (str_split($row) as $ch) {
                if (ctype_digit($ch)) {
                    $file += (int) $ch;
                } elseif (strpos('PNBRQKpnbrqk', $ch) !== false && $file < 8) {
                    $g->board[$rank * 8 + $file] = $ch;
                    $file++;
                } else {
                    throw new InvalidArgumentException('FEN invalide');
                }
            }
        }
        $g->turn = $parts[1] === 'b' ? 'b' : 'w';
        $g->castling = $parts[2] === '-' ? '' : $parts[2];
        $g->ep = $parts[3] === '-' ? -1 : self::sq($parts[3]);
        $g->halfmove = (int) ($parts[4] ?? 0);
        $g->fullmove = max(1, (int) ($parts[5] ?? 1));
        return $g;
    }

    public function fen(): string
    {
        return $this->positionKey() . ' ' . $this->halfmove . ' ' . $this->fullmove;
    }

    /** FEN sans les compteurs (sert à détecter les répétitions) */
    public function positionKey(): string
    {
        $rows = [];
        for ($rank = 7; $rank >= 0; $rank--) {
            $row = '';
            $empty = 0;
            for ($file = 0; $file < 8; $file++) {
                $p = $this->board[$rank * 8 + $file];
                if ($p === '') {
                    $empty++;
                } else {
                    $row .= ($empty ?: '') . $p;
                    $empty = 0;
                }
            }
            $rows[] = $row . ($empty ?: '');
        }
        return implode('/', $rows) . ' ' . $this->turn . ' ' . ($this->castling ?: '-') . ' ' . ($this->ep >= 0 ? self::name($this->ep) : '-');
    }

    public static function sq(string $name): int
    {
        if (!preg_match('/^[a-h][1-8]$/', $name)) {
            return -1;
        }
        return (ord($name[1]) - 49) * 8 + (ord($name[0]) - 97);
    }

    public static function name(int $sq): string
    {
        return chr(97 + $sq % 8) . chr(49 + intdiv($sq, 8));
    }

    // ------------------------------------------------------------------
    // Génération des coups
    // ------------------------------------------------------------------

    private static function colorOf(string $p): string
    {
        return $p === '' ? '' : (ctype_upper($p) ? 'w' : 'b');
    }

    /** La case $sq est-elle attaquée par la couleur $by ? */
    public function attacked(int $sq, string $by): bool
    {
        $r = intdiv($sq, 8);
        $f = $sq % 8;
        $b = $this->board;
        $up = $by === 'w';

        // Pions
        $pr = $up ? $r - 1 : $r + 1;
        $pawn = $up ? 'P' : 'p';
        if ($pr >= 0 && $pr < 8) {
            if ($f > 0 && $b[$pr * 8 + $f - 1] === $pawn) return true;
            if ($f < 7 && $b[$pr * 8 + $f + 1] === $pawn) return true;
        }
        // Cavaliers
        $knight = $up ? 'N' : 'n';
        foreach (self::KNIGHT as [$dr, $df]) {
            $nr = $r + $dr; $nf = $f + $df;
            if ($nr >= 0 && $nr < 8 && $nf >= 0 && $nf < 8 && $b[$nr * 8 + $nf] === $knight) return true;
        }
        // Roi
        $king = $up ? 'K' : 'k';
        foreach (self::KING as [$dr, $df]) {
            $nr = $r + $dr; $nf = $f + $df;
            if ($nr >= 0 && $nr < 8 && $nf >= 0 && $nf < 8 && $b[$nr * 8 + $nf] === $king) return true;
        }
        // Lignes (tour / dame) puis diagonales (fou / dame)
        foreach ([[self::ROOK_DIRS, $up ? 'RQ' : 'rq'], [self::BISHOP_DIRS, $up ? 'BQ' : 'bq']] as [$dirs, $sliders]) {
            foreach ($dirs as [$dr, $df]) {
                $nr = $r + $dr; $nf = $f + $df;
                while ($nr >= 0 && $nr < 8 && $nf >= 0 && $nf < 8) {
                    $p = $b[$nr * 8 + $nf];
                    if ($p !== '') {
                        if (strpos($sliders, $p) !== false) return true;
                        break;
                    }
                    $nr += $dr; $nf += $df;
                }
            }
        }
        return false;
    }

    public function kingSquare(string $color): int
    {
        $k = $color === 'w' ? 'K' : 'k';
        $i = array_search($k, $this->board, true);
        return $i === false ? -1 : $i;
    }

    public function inCheck(?string $color = null): bool
    {
        $color ??= $this->turn;
        $k = $this->kingSquare($color);
        return $k >= 0 && $this->attacked($k, $color === 'w' ? 'b' : 'w');
    }

    /** Coups pseudo-légaux : ['from','to','promo','flag'] */
    private function pseudoMoves(): array
    {
        $moves = [];
        $us = $this->turn;
        $them = $us === 'w' ? 'b' : 'w';
        $b = $this->board;

        for ($sq = 0; $sq < 64; $sq++) {
            $p = $b[$sq];
            if ($p === '' || self::colorOf($p) !== $us) {
                continue;
            }
            $r = intdiv($sq, 8);
            $f = $sq % 8;
            $type = strtolower($p);

            if ($type === 'p') {
                $dir = $us === 'w' ? 1 : -1;
                $startRank = $us === 'w' ? 1 : 6;
                $lastRank = $us === 'w' ? 7 : 0;
                $one = $sq + 8 * $dir;
                if ($one >= 0 && $one < 64 && $b[$one] === '') {
                    $this->addPawn($moves, $sq, $one, intdiv($one, 8) === $lastRank, 'n');
                    $two = $sq + 16 * $dir;
                    if ($r === $startRank && $b[$two] === '') {
                        $moves[] = ['from' => $sq, 'to' => $two, 'promo' => null, 'flag' => '2'];
                    }
                }
                foreach ([-1, 1] as $df) {
                    $nf = $f + $df;
                    $nr = $r + $dir;
                    if ($nf < 0 || $nf > 7 || $nr < 0 || $nr > 7) continue;
                    $to = $nr * 8 + $nf;
                    if ($b[$to] !== '' && self::colorOf($b[$to]) === $them) {
                        $this->addPawn($moves, $sq, $to, $nr === $lastRank, 'c');
                    } elseif ($to === $this->ep) {
                        $moves[] = ['from' => $sq, 'to' => $to, 'promo' => null, 'flag' => 'ep'];
                    }
                }
                continue;
            }

            if ($type === 'n' || $type === 'k') {
                foreach ($type === 'n' ? self::KNIGHT : self::KING as [$dr, $df]) {
                    $nr = $r + $dr; $nf = $f + $df;
                    if ($nr < 0 || $nr > 7 || $nf < 0 || $nf > 7) continue;
                    $to = $nr * 8 + $nf;
                    if (self::colorOf($b[$to]) !== $us) {
                        $moves[] = ['from' => $sq, 'to' => $to, 'promo' => null, 'flag' => $b[$to] === '' ? 'n' : 'c'];
                    }
                }
                if ($type === 'k') {
                    $this->addCastles($moves, $sq);
                }
                continue;
            }

            $dirs = $type === 'r' ? self::ROOK_DIRS : ($type === 'b' ? self::BISHOP_DIRS : array_merge(self::ROOK_DIRS, self::BISHOP_DIRS));
            foreach ($dirs as [$dr, $df]) {
                $nr = $r + $dr; $nf = $f + $df;
                while ($nr >= 0 && $nr < 8 && $nf >= 0 && $nf < 8) {
                    $to = $nr * 8 + $nf;
                    if ($b[$to] === '') {
                        $moves[] = ['from' => $sq, 'to' => $to, 'promo' => null, 'flag' => 'n'];
                    } else {
                        if (self::colorOf($b[$to]) === $them) {
                            $moves[] = ['from' => $sq, 'to' => $to, 'promo' => null, 'flag' => 'c'];
                        }
                        break;
                    }
                    $nr += $dr; $nf += $df;
                }
            }
        }
        return $moves;
    }

    private function addPawn(array &$moves, int $from, int $to, bool $promotes, string $flag): void
    {
        if (!$promotes) {
            $moves[] = ['from' => $from, 'to' => $to, 'promo' => null, 'flag' => $flag];
            return;
        }
        foreach (['q', 'r', 'b', 'n'] as $promo) {
            $moves[] = ['from' => $from, 'to' => $to, 'promo' => $promo, 'flag' => $flag];
        }
    }

    private function addCastles(array &$moves, int $kingSq): void
    {
        $us = $this->turn;
        $them = $us === 'w' ? 'b' : 'w';
        $home = $us === 'w' ? 4 : 60;
        if ($kingSq !== $home || $this->attacked($home, $them)) {
            return;
        }
        $b = $this->board;
        $rook = $us === 'w' ? 'R' : 'r';
        // Petit roque
        if (strpos($this->castling, $us === 'w' ? 'K' : 'k') !== false
            && $b[$home + 1] === '' && $b[$home + 2] === '' && $b[$home + 3] === $rook
            && !$this->attacked($home + 1, $them) && !$this->attacked($home + 2, $them)) {
            $moves[] = ['from' => $home, 'to' => $home + 2, 'promo' => null, 'flag' => 'k'];
        }
        // Grand roque
        if (strpos($this->castling, $us === 'w' ? 'Q' : 'q') !== false
            && $b[$home - 1] === '' && $b[$home - 2] === '' && $b[$home - 3] === '' && $b[$home - 4] === $rook
            && !$this->attacked($home - 1, $them) && !$this->attacked($home - 2, $them)) {
            $moves[] = ['from' => $home, 'to' => $home - 2, 'promo' => null, 'flag' => 'q'];
        }
    }

    /** Applique un coup sans vérifier sa légalité */
    private function apply(array $m): void
    {
        $us = $this->turn;
        $from = $m['from'];
        $to = $m['to'];
        $piece = $this->board[$from];
        $captured = $this->board[$to];

        $this->board[$to] = $m['promo'] ? ($us === 'w' ? strtoupper($m['promo']) : $m['promo']) : $piece;
        $this->board[$from] = '';

        if ($m['flag'] === 'ep') {
            $this->board[$to + ($us === 'w' ? -8 : 8)] = '';
            $captured = 'p';
        } elseif ($m['flag'] === 'k') {
            $this->board[$from + 1] = $this->board[$from + 3];
            $this->board[$from + 3] = '';
        } elseif ($m['flag'] === 'q') {
            $this->board[$from - 1] = $this->board[$from - 4];
            $this->board[$from - 4] = '';
        }

        // Droits de roque : roi ou tour déplacés / tour capturée
        $lose = [4 => 'KQ', 60 => 'kq', 0 => 'Q', 7 => 'K', 56 => 'q', 63 => 'k'];
        foreach ([$from, $to] as $s) {
            if (isset($lose[$s])) {
                $this->castling = str_replace(str_split($lose[$s]), '', $this->castling);
            }
        }

        $this->ep = $m['flag'] === '2' ? ($from + $to) >> 1 : -1;
        $this->halfmove = (strtolower($piece) === 'p' || $captured !== '') ? 0 : $this->halfmove + 1;
        if ($us === 'b') {
            $this->fullmove++;
        }
        $this->turn = $us === 'w' ? 'b' : 'w';
    }

    /** Coups légaux du joueur au trait */
    public function legalMoves(): array
    {
        $legal = [];
        $us = $this->turn;
        foreach ($this->pseudoMoves() as $m) {
            $copy = clone $this;
            $copy->apply($m);
            if (!$copy->inCheck($us)) {
                $legal[] = $m;
            }
        }
        return $legal;
    }

    /**
     * Joue un coup au format UCI (« e2e4 », « e7e8q »).
     * Retourne le coup détaillé, ou null s'il est illégal.
     */
    public function play(string $uci): ?array
    {
        if (!preg_match('/^([a-h][1-8])([a-h][1-8])([qrbn])?$/', strtolower($uci), $mm)) {
            return null;
        }
        $from = self::sq($mm[1]);
        $to = self::sq($mm[2]);
        $promo = $mm[3] ?? null;

        foreach ($this->legalMoves() as $m) {
            if ($m['from'] === $from && $m['to'] === $to) {
                // Promotion sans pièce précisée : dame par défaut
                if ($m['promo'] !== null && $m['promo'] !== ($promo ?: 'q')) {
                    continue;
                }
                $captured = $m['flag'] === 'ep' ? ($this->turn === 'w' ? 'p' : 'P') : $this->board[$to];
                $piece = $this->board[$from];
                $this->apply($m);
                return $m + ['uci' => $mm[1] . $mm[2] . ($m['promo'] ?? ''), 'piece' => $piece, 'captured' => $captured];
            }
        }
        return null;
    }

    /** Matériel insuffisant pour mater (roi seul, roi + mineure, fous de même couleur) */
    public function insufficientMaterial(): bool
    {
        $minors = [];
        foreach ($this->board as $sq => $p) {
            if ($p === '' || strtolower($p) === 'k') continue;
            $t = strtolower($p);
            if ($t === 'p' || $t === 'r' || $t === 'q') return false;
            $minors[] = [$t, (intdiv($sq, 8) + $sq % 8) % 2];
        }
        if (count($minors) <= 1) return true;
        // Uniquement des fous, tous sur la même couleur de case
        $colors = [];
        foreach ($minors as [$t, $c]) {
            if ($t !== 'b') return false;
            $colors[$c] = true;
        }
        return count($colors) === 1;
    }

    /** État de la partie pour le joueur au trait */
    public function status(): string
    {
        if (!$this->legalMoves()) {
            return $this->inCheck() ? 'checkmate' : 'stalemate';
        }
        if ($this->halfmove >= 100) return 'draw50';
        if ($this->insufficientMaterial()) return 'material';
        return 'playing';
    }

    /** Compte les positions (tests de validité du générateur) */
    public function perft(int $depth): int
    {
        if ($depth === 0) return 1;
        $moves = $this->legalMoves();
        if ($depth === 1) return count($moves);
        $n = 0;
        foreach ($moves as $m) {
            $copy = clone $this;
            $copy->apply($m);
            $n += $copy->perft($depth - 1);
        }
        return $n;
    }
}
