class Puissance4 {
    constructor() {
        this.rows = 6;
        this.cols = 7;
        this.board = []; // 0=Vide, 1=Rouge, 2=Jaune
        this.currentPlayer = 1;
        this.gameActive = false;
        this.mode = 'pvc'; // 'pvc' (Bot) ou 'pvp' (Ami)
        this.isBotThinking = false;
        this.startTime = 0;
    }

    start(mode) {
        this.mode = mode;
        this.reset();
        document.getElementById('mode-selection').style.display = 'none';
        document.getElementById('game-area').style.display = 'block';
    }

    reset() {
        // Créer grille vide
        this.board = Array(this.rows).fill().map(() => Array(this.cols).fill(0));
        this.currentPlayer = 1;
        this.gameActive = true;
        this.isBotThinking = false;
        this.startTime = Date.now();
        this.render();
        this.updateStatus();
    }

    render() {
        const boardDiv = document.getElementById('p4-board');
        boardDiv.innerHTML = '';

        // On dessine les cases (de haut en bas, gauche à droite)
        for (let r = 0; r < this.rows; r++) {
            for (let c = 0; c < this.cols; c++) {
                const cell = document.createElement('div');
                cell.className = 'p4-cell';
                cell.dataset.col = c; // Pour savoir quelle colonne a été cliquée

                if (this.board[r][c] === 1) cell.classList.add('red');
                else if (this.board[r][c] === 2) cell.classList.add('yellow');

                // Clic sur n'importe quelle case de la colonne = Jouer dans cette colonne
                cell.onclick = () => this.handleClick(c);

                boardDiv.appendChild(cell);
            }
        }
    }

    handleClick(col) {
        if (!this.gameActive || this.isBotThinking) return;

        // Vérifier si la colonne est pleine
        if (this.board[0][col] !== 0) return;

        // Jouer le coup
        GH.sound('drop');
        this.playMove(col, this.currentPlayer);

        // Vérifier victoire
        if (this.checkWin(this.currentPlayer)) {
            this.endGame(this.currentPlayer);
            return;
        }

        // Vérifier égalité (Grille pleine)
        if (this.checkDraw()) {
            this.endGame(0);
            return;
        }

        // Changer de joueur
        this.switchPlayer();
    }

    playMove(col, player) {
        // Trouver la première case vide en partant du bas
        for (let r = this.rows - 1; r >= 0; r--) {
            if (this.board[r][col] === 0) {
                this.board[r][col] = player;

                // Animation simple : mettre à jour le DOM immédiatement
                // (Idéalement on ferait une anim de chute, mais restons simple pour l'instant)
                this.render();
                return r; // Retourne la ligne jouée
            }
        }
        return -1;
    }

    switchPlayer() {
        this.currentPlayer = (this.currentPlayer === 1) ? 2 : 1;
        this.updateStatus();

        // Si c'est au Bot de jouer
        if (this.mode === 'pvc' && this.currentPlayer === 2) {
            this.isBotThinking = true;
            // Petit délai pour simuler la réflexion
            setTimeout(() => this.botTurn(), 600);
        }
    }

    updateStatus() {
        const el = document.getElementById('status-display');
        if (this.currentPlayer === 1) {
            el.textContent = "Tour du Rouge";
            el.className = "status-display player1";
        } else {
            el.textContent = (this.mode === 'pvc') ? "Tour du Bot..." : "Tour du Jaune";
            el.className = "status-display player2";
        }
    }

    // --- INTELLIGENCE ARTIFICIELLE (BOT) ---
    botTurn() {
        const difficulty = document.getElementById('p4-difficulty')?.value || 'medium';
        const bestCol = this.chooseBotMove(difficulty);

        if (bestCol !== -1) {
            this.playMove(bestCol, 2);

            if (this.checkWin(2)) {
                this.endGame(2);
            } else if (this.checkDraw()) {
                this.endGame(0);
            } else {
                this.currentPlayer = 1;
                this.isBotThinking = false;
                this.updateStatus();
            }
        }
    }

    /**
     * Facile : gagne si possible, bloque une fois sur deux, sinon joue au hasard.
     * Moyen / Difficile : minimax avec élagage alpha-bêta (4 ou 6 coups d'avance).
     */
    chooseBotMove(difficulty) {
        const valid = this.validCols();
        if (valid.length === 0) return -1;

        if (difficulty === 'easy') {
            let col = this.findWinningMove(2);
            if (col === -1 && Math.random() < 0.5) col = this.findWinningMove(1);
            return col !== -1 ? col : valid[Math.floor(Math.random() * valid.length)];
        }

        const depth = difficulty === 'hard' ? 6 : 4;
        const [, col] = this.minimax(depth, -Infinity, Infinity, true);
        return col ?? valid[0];
    }

    // Colonnes jouables, du centre vers les bords (meilleur élagage)
    validCols() {
        return [3, 2, 4, 1, 5, 0, 6].filter(c => this.board[0][c] === 0);
    }

    dropRow(col) {
        for (let r = this.rows - 1; r >= 0; r--) {
            if (this.board[r][col] === 0) return r;
        }
        return -1;
    }

    minimax(depth, alpha, beta, maximizing) {
        if (this.checkWin(2)) return [1000000 + depth, null];
        if (this.checkWin(1)) return [-1000000 - depth, null];
        const valid = this.validCols();
        if (valid.length === 0) return [0, null];
        if (depth === 0) return [this.evaluateBoard(), null];

        let bestCol = valid[0];
        let best = maximizing ? -Infinity : Infinity;
        for (const c of valid) {
            const r = this.dropRow(c);
            this.board[r][c] = maximizing ? 2 : 1;
            const [score] = this.minimax(depth - 1, alpha, beta, !maximizing);
            this.board[r][c] = 0;

            if (maximizing ? score > best : score < best) {
                best = score;
                bestCol = c;
            }
            if (maximizing) alpha = Math.max(alpha, best);
            else beta = Math.min(beta, best);
            if (alpha >= beta) break;
        }
        return [best, bestCol];
    }

    // Heuristique : contrôle du centre + fenêtres de 4 cases prometteuses
    evaluateBoard() {
        let score = 0;
        for (let r = 0; r < this.rows; r++) {
            if (this.board[r][3] === 2) score += 3;
            else if (this.board[r][3] === 1) score -= 3;
        }

        const windowScore = (cells) => {
            const bot = cells.filter(v => v === 2).length;
            const human = cells.filter(v => v === 1).length;
            const empty = 4 - bot - human;
            if (bot === 3 && empty === 1) return 5;
            if (bot === 2 && empty === 2) return 2;
            if (human === 3 && empty === 1) return -4;
            if (human === 2 && empty === 2) return -1;
            return 0;
        };

        const b = this.board;
        for (let r = 0; r < this.rows; r++) {
            for (let c = 0; c < this.cols; c++) {
                if (c + 3 < this.cols) score += windowScore([b[r][c], b[r][c + 1], b[r][c + 2], b[r][c + 3]]);
                if (r + 3 < this.rows) score += windowScore([b[r][c], b[r + 1][c], b[r + 2][c], b[r + 3][c]]);
                if (r + 3 < this.rows && c + 3 < this.cols) score += windowScore([b[r][c], b[r + 1][c + 1], b[r + 2][c + 2], b[r + 3][c + 3]]);
                if (r - 3 >= 0 && c + 3 < this.cols) score += windowScore([b[r][c], b[r - 1][c + 1], b[r - 2][c + 2], b[r - 3][c + 3]]);
            }
        }
        return score;
    }

    // Simule un coup pour voir si ça gagne
    findWinningMove(player) {
        for (let c = 0; c < this.cols; c++) {
            // Si colonne pleine, on passe
            if (this.board[0][c] !== 0) continue;

            // Simuler le coup
            // On doit trouver où le pion tomberait
            let r = -1;
            for (let row = this.rows - 1; row >= 0; row--) {
                if (this.board[row][c] === 0) { r = row; break; }
            }

            // On pose le pion temporairement
            this.board[r][c] = player;
            const win = this.checkWin(player);
            // On annule le coup
            this.board[r][c] = 0;

            if (win) return c;
        }
        return -1;
    }

    // --- VÉRIFICATION VICTOIRE ---
    checkWin(p) {
        // Horizontal
        for (let r = 0; r < this.rows; r++) {
            for (let c = 0; c < this.cols - 3; c++) {
                if (this.board[r][c] === p && this.board[r][c+1] === p && this.board[r][c+2] === p && this.board[r][c+3] === p) return true;
            }
        }
        // Vertical
        for (let r = 0; r < this.rows - 3; r++) {
            for (let c = 0; c < this.cols; c++) {
                if (this.board[r][c] === p && this.board[r+1][c] === p && this.board[r+2][c] === p && this.board[r+3][c] === p) return true;
            }
        }
        // Diagonale /
        for (let r = 3; r < this.rows; r++) {
            for (let c = 0; c < this.cols - 3; c++) {
                if (this.board[r][c] === p && this.board[r-1][c+1] === p && this.board[r-2][c+2] === p && this.board[r-3][c+3] === p) return true;
            }
        }
        // Diagonale \
        for (let r = 0; r < this.rows - 3; r++) {
            for (let c = 0; c < this.cols - 3; c++) {
                if (this.board[r][c] === p && this.board[r+1][c+1] === p && this.board[r+2][c+2] === p && this.board[r+3][c+3] === p) return true;
            }
        }
        return false;
    }

    checkDraw() {
        // Si la première ligne est pleine, c'est fini
        return !this.board[0].includes(0);
    }

    async endGame(winner) {
        this.gameActive = false;
        this.isBotThinking = false;
        const el = document.getElementById('status-display');

        let msg = "";
        let won = false;

        if (winner === 0) {
            msg = 'Match nul !';
        } else if (winner === 1) {
            msg = this.mode === 'pvc' ? 'Victoire !' : 'Les rouges gagnent !';
            won = true;
        } else {
            msg = this.mode === 'pvc' ? "L'IA l'emporte…" : 'Les dorés gagnent !';
        }

        el.textContent = msg;
        el.className = 'status-display ' + (winner === 0 ? '' : winner === 1 ? 'player1' : 'player2');
        const humanWon = this.mode === 'pvp' ? winner !== 0 : won;
        setTimeout(() => {
            GH.celebrate({
                won: humanWon,
                art: winner === 0 ? 'token-anchor' : humanWon ? 'chest-open' : 'chest-closed',
                title: msg,
                text: winner === 0 ? 'Grille pleine, personne ne coule.' : humanWon ? 'Quatre jetons bien alignés.' : 'Prends ta revanche, moussaillon.',
                actions: '<button class="btn btn-primary" data-close onclick="resetGame()">Rejouer</button><button class="btn" data-close onclick="location.reload()">Changer de mode</button>',
            });
            if (this.mode !== 'pvc') GH.sound(winner === 0 ? 'lose' : 'win');
        }, 600);

        // Sauvegarder uniquement si on jouait contre le bot et qu'on a gagné
        if (this.mode === 'pvc') {
            const duration = Math.floor((Date.now() - this.startTime) / 1000);
            await this.saveScore(won, duration);
        }
    }

    async saveScore(won, duration) {
        await GH.saveScore('puissance4', { won, score: won ? 500 : 0, duration });
    }
}

window.p4Game = new Puissance4();