<?php
/**
 * Règles des duels en ligne : Puissance 4 et Échecs.
 * (Les salles elles-mêmes sont gérées par src/rooms.php.)
 */

require_once __DIR__ . '/Chess/Chess.php';

// ------------------------------------------------------------
// Puissance 4
// ------------------------------------------------------------

const P4_ROWS = 6;
const P4_COLS = 7;

function p4EmptyBoard(): array
{
    return array_fill(0, P4_ROWS, array_fill(0, P4_COLS, 0));
}

/** Plateau d'une salle (accepte l'ancien format où l'état était directement la grille) */
function p4Board(array $state): array
{
    if (isset($state[0]) && is_array($state[0])) {
        $state = ['board' => $state];
    }
    $board = $state['board'] ?? p4EmptyBoard();
    return array_map(fn ($row) => array_map('intval', $row), $board);
}

/** Cases gagnantes ([[r,c]…]) ou [] */
function p4WinningLine(array $b, int $player): array
{
    foreach ([[0, 1], [1, 0], [1, 1], [1, -1]] as [$dr, $dc]) {
        for ($r = 0; $r < P4_ROWS; $r++) {
            for ($c = 0; $c < P4_COLS; $c++) {
                $line = [];
                for ($k = 0; $k < 4; $k++) {
                    $nr = $r + $dr * $k;
                    $nc = $c + $dc * $k;
                    if ($nr < 0 || $nr >= P4_ROWS || $nc < 0 || $nc >= P4_COLS || $b[$nr][$nc] !== $player) {
                        break;
                    }
                    $line[] = [$nr, $nc];
                }
                if (count($line) === 4) {
                    return $line;
                }
            }
        }
    }
    return [];
}

/** Le créateur (joueur 1, rouge) commence */
function p4Init(array $state, int $p1, int $p2): array
{
    $state['board'] = p4Board($state);
    $state['first_turn'] = $p1;
    return $state;
}

// ------------------------------------------------------------
// Échecs
// ------------------------------------------------------------

function chessInitialState(): array
{
    return ['fen' => Chess::START, 'moves' => [], 'positions' => [], 'white' => null, 'last' => null, 'draw_offer' => null];
}

/** Couleurs tirées au sort à l'arrivée du 2e joueur ; les blancs commencent */
function chessInit(array $state, int $p1, int $p2): array
{
    $state += chessInitialState();
    $state['white'] = random_int(0, 1) ? $p1 : $p2;
    $state['first_turn'] = $state['white'];
    $key = Chess::fromFen($state['fen'])->positionKey();
    $state['positions'] = [$key => 1];
    return $state;
}
