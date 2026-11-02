/**
 * Échecs contre l'ordinateur (chess.js 0.10.3 + chessboard.js 1.0.0)
 * IA : minimax avec élagage alpha-bêta + tables de position des pièces.
 *   Débutant : 1 coup d'avance avec beaucoup de hasard
 *   Moyen    : 2 coups d'avance
 *   Avancé   : 3 coups d'avance
 */
class ChessGame {
    constructor() {
        this.game = new Chess();
        this.board = null;
        this.thinking = false;
        this.finished = false;
        this.startTime = Date.now();
        this.init();
    }

    init() {
        this.board = Chessboard('board', {
            draggable: true,
            position: 'start',
            pieceTheme: 'https://chessboardjs.com/img/chesspieces/wikipedia/{piece}.png',
            onDragStart: (source, piece) => {
                if (this.thinking || this.game.game_over()) return false;
                if (piece.startsWith('b')) return false; // le joueur a les blancs
            },
            onDrop: (source, target) => {
                const move = this.game.move({ from: source, to: target, promotion: 'q' });
                if (move === null) return 'snapback';
                this.afterMove();
                if (!this.game.game_over()) {
                    this.thinking = true;
                    this.updateStatus();
                    setTimeout(() => this.aiMove(), 250);
                }
            },
            onSnapEnd: () => this.board.position(this.game.fen()),
        });
        window.addEventListener('resize', () => this.board.resize());
        this.updateStatus();
    }

    get level() {
        return parseInt(document.getElementById('chess-diff')?.value || '2', 10);
    }

    aiMove() {
        const move = this.chooseMove(this.level);
        if (move) this.game.move(move);
        this.thinking = false;
        this.board.position(this.game.fen());
        this.afterMove();
    }

    afterMove() {
        this.updateStatus();
        if (this.game.game_over() && !this.finished) {
            this.finished = true;
            this.endGame();
        }
    }

    // ------------------------------------------------------------------
    // IA
    // ------------------------------------------------------------------

    chooseMove(level) {
        const moves = this.orderMoves(this.game.moves({ verbose: true }));
        if (!moves.length) return null;

        const depth = level >= 3 ? 3 : level === 2 ? 2 : 1;
        const noise = level === 1 ? 150 : level === 2 ? 15 : 0;

        let best = null;
        let bestScore = Infinity; // l'IA joue les noirs : elle minimise
        for (const move of moves) {
            this.game.move(move);
            const score = this.minimax(depth - 1, -Infinity, Infinity, true) + (Math.random() - 0.5) * noise;
            this.game.undo();
            if (score < bestScore) {
                bestScore = score;
                best = move;
            }
        }
        return best;
    }

    minimax(depth, alpha, beta, whiteToMove) {
        if (depth === 0) return this.evaluate();
        const moves = this.orderMoves(this.game.moves({ verbose: true }));
        if (!moves.length) {
            if (this.game.in_checkmate()) return whiteToMove ? -100000 - depth : 100000 + depth;
            return 0; // pat
        }

        if (whiteToMove) {
            let best = -Infinity;
            for (const m of moves) {
                this.game.move(m);
                best = Math.max(best, this.minimax(depth - 1, alpha, beta, false));
                this.game.undo();
                alpha = Math.max(alpha, best);
                if (alpha >= beta) break;
            }
            return best;
        }
        let best = Infinity;
        for (const m of moves) {
            this.game.move(m);
            best = Math.min(best, this.minimax(depth - 1, alpha, beta, true));
            this.game.undo();
            beta = Math.min(beta, best);
            if (alpha >= beta) break;
        }
        return best;
    }

    // Les captures (surtout des grosses pièces) d'abord : l'élagage est bien plus efficace
    orderMoves(moves) {
        const v = ChessGame.VALUES;
        return moves.sort((a, b) =>
            ((b.captured ? v[b.captured] * 10 - v[b.piece] : 0) + (b.promotion ? 800 : 0)) -
            ((a.captured ? v[a.captured] * 10 - v[a.piece] : 0) + (a.promotion ? 800 : 0)));
    }

    /** Score positif = avantage blanc */
    evaluate() {
        const board = this.game.board();
        let score = 0;
        for (let r = 0; r < 8; r++) {
            for (let c = 0; c < 8; c++) {
                const p = board[r][c];
                if (!p) continue;
                const table = ChessGame.PST[p.type];
                const bonus = p.color === 'w' ? table[r][c] : table[7 - r][c];
                const value = ChessGame.VALUES[p.type] + bonus;
                score += p.color === 'w' ? value : -value;
            }
        }
        return score;
    }

    // ------------------------------------------------------------------
    // Interface
    // ------------------------------------------------------------------

    updateStatus() {
        const g = this.game;
        const turn = g.turn() === 'w' ? 'Blancs' : 'Noirs';
        let status;
        if (g.in_checkmate()) {
            status = g.turn() === 'b' ? 'Échec et mat, tu as gagné !' : "Échec et mat… l'IA l'emporte.";
        } else if (g.in_draw() || g.in_stalemate() || g.in_threefold_repetition()) {
            status = 'Partie nulle.';
        } else if (this.thinking) {
            status = "Le capitaine réfléchit…";
        } else {
            status = `${turn} à jouer${g.in_check() ? ' (échec !)' : ''}`;
        }
        document.getElementById('status').textContent = status;
        if (g.history().length) GH.sound(g.in_check() ? 'coin' : 'move');
    }

    async endGame() {
        const won = this.game.in_checkmate() && this.game.turn() === 'b';
        const duration = Math.floor((Date.now() - this.startTime) / 1000);
        const base = { 1: 500, 2: 1000, 3: 2000 }[this.level] || 1000;
        const score = won ? Math.max(100, base - duration) : 0;
        const draw = !this.game.in_checkmate();
        GH.saveScore('echecs', { won, score, duration });
        setTimeout(() => GH.celebrate({
            won,
            art: won ? 'chest-open' : draw ? 'token-tower' : 'chest-closed',
            title: won ? 'Échec et mat !' : draw ? 'Partie nulle' : 'Le capitaine gagne',
            text: won ? `Victoire au niveau ${this.level}, ${score} points.` : draw ? 'Personne ne prend le navire.' : 'Analyse, ajuste, recommence.',
            actions: '<button class="btn btn-primary" data-close onclick="chessGame.reset()">Nouvelle partie</button><a class="btn btn-sea" href="/?page=echecs-online">Jouer en ligne</a>',
        }), 600);
    }

    reset() {
        if (this.thinking) return;
        this.game.reset();
        this.board.start();
        this.finished = false;
        this.startTime = Date.now();
        this.updateStatus();
    }
}

ChessGame.VALUES = { p: 100, n: 320, b: 330, r: 500, q: 900, k: 20000 };

// Tables de position (point de vue des blancs, rangée 8 en haut)
ChessGame.PST = {
    p: [
        [0, 0, 0, 0, 0, 0, 0, 0],
        [50, 50, 50, 50, 50, 50, 50, 50],
        [10, 10, 20, 30, 30, 20, 10, 10],
        [5, 5, 10, 25, 25, 10, 5, 5],
        [0, 0, 0, 20, 20, 0, 0, 0],
        [5, -5, -10, 0, 0, -10, -5, 5],
        [5, 10, 10, -20, -20, 10, 10, 5],
        [0, 0, 0, 0, 0, 0, 0, 0],
    ],
    n: [
        [-50, -40, -30, -30, -30, -30, -40, -50],
        [-40, -20, 0, 0, 0, 0, -20, -40],
        [-30, 0, 10, 15, 15, 10, 0, -30],
        [-30, 5, 15, 20, 20, 15, 5, -30],
        [-30, 0, 15, 20, 20, 15, 0, -30],
        [-30, 5, 10, 15, 15, 10, 5, -30],
        [-40, -20, 0, 5, 5, 0, -20, -40],
        [-50, -40, -30, -30, -30, -30, -40, -50],
    ],
    b: [
        [-20, -10, -10, -10, -10, -10, -10, -20],
        [-10, 0, 0, 0, 0, 0, 0, -10],
        [-10, 0, 5, 10, 10, 5, 0, -10],
        [-10, 5, 5, 10, 10, 5, 5, -10],
        [-10, 0, 10, 10, 10, 10, 0, -10],
        [-10, 10, 10, 10, 10, 10, 10, -10],
        [-10, 5, 0, 0, 0, 0, 5, -10],
        [-20, -10, -10, -10, -10, -10, -10, -20],
    ],
    r: [
        [0, 0, 0, 0, 0, 0, 0, 0],
        [5, 10, 10, 10, 10, 10, 10, 5],
        [-5, 0, 0, 0, 0, 0, 0, -5],
        [-5, 0, 0, 0, 0, 0, 0, -5],
        [-5, 0, 0, 0, 0, 0, 0, -5],
        [-5, 0, 0, 0, 0, 0, 0, -5],
        [-5, 0, 0, 0, 0, 0, 0, -5],
        [0, 0, 0, 5, 5, 0, 0, 0],
    ],
    q: [
        [-20, -10, -10, -5, -5, -10, -10, -20],
        [-10, 0, 0, 0, 0, 0, 0, -10],
        [-10, 0, 5, 5, 5, 5, 0, -10],
        [-5, 0, 5, 5, 5, 5, 0, -5],
        [0, 0, 5, 5, 5, 5, 0, -5],
        [-10, 5, 5, 5, 5, 5, 0, -10],
        [-10, 0, 5, 0, 0, 0, 0, -10],
        [-20, -10, -10, -5, -5, -10, -10, -20],
    ],
    k: [
        [-30, -40, -40, -50, -50, -40, -40, -30],
        [-30, -40, -40, -50, -50, -40, -40, -30],
        [-30, -40, -40, -50, -50, -40, -40, -30],
        [-30, -40, -40, -50, -50, -40, -40, -30],
        [-20, -30, -30, -40, -40, -30, -30, -20],
        [-10, -20, -20, -20, -20, -20, -20, -10],
        [20, 20, 0, 0, 0, 0, 20, 20],
        [20, 30, 10, 0, 0, 10, 30, 20],
    ],
};

document.addEventListener('DOMContentLoaded', () => {
    window.chessGame = new ChessGame();
});
