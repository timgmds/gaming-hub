/**
 * Gaming Hub - Sudoku (générateur + partie)
 * Défi du jour : grille « moyen » générée à partir de la graine commune.
 */

class SudokuGame {
    constructor() {
        this.grid = [];      // Grille solution complète
        this.display = [];   // Grille affichée (avec trous)
        this.initial = [];   // Masque des cases fixes
        this.selectedCell = null; // {r, c}
        this.difficulty = 'easy';
        this.gameOver = false;

        this.timer = { start: 0, interval: null };

        this.init();
    }

    isDaily() {
        return !!(GH.daily && GH.daily.game === 'sudoku');
    }

    init() {
        this.startNewGame(this.isDaily() ? 'medium' : 'easy');

        // Gestion Clavier Physique
        document.addEventListener('keydown', (e) => {
            if (this.gameOver) return;
            const num = parseInt(e.key);

            // Chiffres 1-9
            if (!isNaN(num) && num >= 1 && num <= 9) {
                this.fillCell(num);
            }
            // Effacer (Backspace / 0)
            else if (e.key === 'Backspace' || e.key === '0' || e.key === 'Delete') {
                this.fillCell(0);
            }
            // Flèches
            else if (e.key.startsWith('Arrow')) {
                e.preventDefault();
                this.moveSelection(e.key);
            }
        });
    }

    // --- GÉNÉRATEUR SUDOKU ---

    generateGrid() {
        // 1. Créer une grille vide
        const grid = Array(9).fill().map(() => Array(9).fill(0));

        // 2. Remplir la diagonale (3 blocs indépendants) pour randomiser
        // Cela permet de ne pas avoir toujours la même grille tout en restant valide
        for (let i = 0; i < 9; i += 3) {
            this.fillBox(grid, i, i);
        }

        // 3. Résoudre le reste (Backtracking)
        this.solveSudoku(grid);
        return grid;
    }

    fillBox(grid, row, col) {
        let num;
        for (let i = 0; i < 3; i++) {
            for (let j = 0; j < 3; j++) {
                do {
                    num = Math.floor(this.rand() * 9) + 1;
                } while (!this.isSafeInBox(grid, row, col, num));
                grid[row + i][col + j] = num;
            }
        }
    }

    isSafeInBox(grid, rowStart, colStart, num) {
        for (let i = 0; i < 3; i++) {
            for (let j = 0; j < 3; j++) {
                if (grid[rowStart + i][colStart + j] === num) return false;
            }
        }
        return true;
    }

    isSafe(grid, row, col, num) {
        // Check Ligne & Colonne
        for (let x = 0; x < 9; x++) {
            if (grid[row][x] === num) return false;
            if (grid[x][col] === num) return false;
        }
        // Check Box 3x3
        const startRow = row - row % 3;
        const startCol = col - col % 3;
        return this.isSafeInBox(grid, startRow, startCol, num);
    }

    solveSudoku(grid) {
        let row = -1;
        let col = -1;
        let isEmpty = false;

        for (let i = 0; i < 9; i++) {
            for (let j = 0; j < 9; j++) {
                if (grid[i][j] === 0) {
                    row = i;
                    col = j;
                    isEmpty = true;
                    break;
                }
            }
            if (isEmpty) break;
        }

        if (!isEmpty) return true; // Grille finie

        // Essayer 1-9
        for (let num = 1; num <= 9; num++) {
            if (this.isSafe(grid, row, col, num)) {
                grid[row][col] = num;
                if (this.solveSudoku(grid)) return true;
                grid[row][col] = 0; // Backtrack
            }
        }
        return false;
    }

    // --- JEU ---

    startNewGame(difficulty) {
        this.difficulty = difficulty;
        this.gameOver = false;
        this.selectedCell = null;
        this.errors = 0;
        this.rand = this.isDaily() ? GH.seeded(GH.daily.seed) : Math.random;
        document.getElementById('message-area').textContent = '';
        document.querySelectorAll('[data-diff]').forEach(b => b.classList.toggle('active', b.dataset.diff === difficulty));

        // 1. Générer solution complète
        this.grid = this.generateGrid();

        // 2. Créer la grille jouable en retirant des chiffres
        // Easy: enlever 30 | Medium: 40 | Hard: 50
        let attempts = difficulty === 'easy' ? 30 : (difficulty === 'medium' ? 45 : 55);

        // Copie profonde
        this.display = JSON.parse(JSON.stringify(this.grid));
        this.initial = Array(9).fill().map(() => Array(9).fill(true));

        while (attempts > 0) {
            let r = Math.floor(this.rand() * 9);
            let c = Math.floor(this.rand() * 9);
            if (this.display[r][c] !== 0) {
                this.display[r][c] = 0;
                this.initial[r][c] = false; // Ce n'est plus une case fixe
                attempts--;
            }
        }

        this.renderGrid();
        this.startTimer();
    }

    renderGrid() {
        const container = document.getElementById('sudoku-grid');
        container.innerHTML = '';

        for (let i = 0; i < 9; i++) {
            for (let j = 0; j < 9; j++) {
                const cell = document.createElement('div');
                cell.className = 'cell';
                cell.dataset.row = i;
                cell.dataset.col = j;

                const val = this.display[i][j];
                if (val !== 0) {
                    cell.textContent = val;
                    if (this.initial[i][j]) cell.classList.add('fixed');
                    else cell.classList.add('user-input');
                }

                cell.onclick = () => this.selectCell(i, j);
                container.appendChild(cell);
            }
        }
    }

    selectCell(r, c) {
        if (this.gameOver) return;

        // Nettoyer sélection précédente
        document.querySelectorAll('.cell').forEach(el => {
            el.classList.remove('selected', 'highlight', 'same-number');
        });

        this.selectedCell = { r, c };
        const cellIndex = r * 9 + c;
        const selectedEl = document.getElementById('sudoku-grid').children[cellIndex];
        selectedEl.classList.add('selected');

        // Mettre en évidence la valeur sélectionnée
        const val = this.display[r][c];
        if (val !== 0) {
            document.querySelectorAll('.cell').forEach(el => {
                if (el.textContent == val) el.classList.add('same-number');
            });
        }

        // Mettre en évidence ligne/colonne
        for (let i = 0; i < 9; i++) {
            // Ligne
            document.getElementById('sudoku-grid').children[r * 9 + i].classList.add('highlight');
            // Colonne
            document.getElementById('sudoku-grid').children[i * 9 + c].classList.add('highlight');
        }
    }

    fillCell(num) {
        if (this.gameOver || !this.selectedCell) return;
        const { r, c } = this.selectedCell;

        // On ne peut pas modifier les cases initiales
        if (this.initial[r][c]) return;

        this.display[r][c] = num;

        const cellIndex = r * 9 + c;
        const el = document.getElementById('sudoku-grid').children[cellIndex];
        el.textContent = num === 0 ? '' : num;
        el.className = 'cell selected user-input'; // Reset classes

        // Vérification d'erreur immédiate (visuelle)
        if (num !== 0 && num !== this.grid[r][c]) {
            el.classList.add('error');
            this.errors++;
            GH.sound('error');
            document.getElementById('message-area').textContent = `${this.errors} erreur${this.errors > 1 ? 's' : ''} (−50 pts chacune)`;
        } else {
            if (num !== 0) GH.sound('move');
            // Si correct, on check la victoire
            if (this.checkWin()) {
                this.endGame();
            }
        }

        // Rafraichir la surbrillance des mêmes chiffres
        this.selectCell(r, c);
    }

    moveSelection(key) {
        if (!this.selectedCell) return this.selectCell(0, 0);
        let { r, c } = this.selectedCell;

        if (key === 'ArrowUp') r = (r - 1 + 9) % 9;
        if (key === 'ArrowDown') r = (r + 1) % 9;
        if (key === 'ArrowLeft') c = (c - 1 + 9) % 9;
        if (key === 'ArrowRight') c = (c + 1) % 9;

        this.selectCell(r, c);
    }

    checkWin() {
        for (let i = 0; i < 9; i++) {
            for (let j = 0; j < 9; j++) {
                if (this.display[i][j] !== this.grid[i][j]) return false;
            }
        }
        return true;
    }

    async endGame() {
        this.gameOver = true;
        clearInterval(this.timer.interval);
        const duration = Math.floor((Date.now() - this.timer.start) / 1000);

        document.getElementById('message-area').textContent = 'Grille résolue !';

        let basePoints = 1000;
        if (this.difficulty === 'medium') basePoints = 2000;
        if (this.difficulty === 'hard') basePoints = 3000;

        // Score minimum garanti de 50 pts ; chaque erreur coûte 50 pts
        const finalScore = Math.floor(Math.max(50, basePoints - (duration * 1.5) - this.errors * 50));
        const time = `${Math.floor(duration / 60)}:${String(duration % 60).padStart(2, '0')}`;
        const daily = this.isDaily();

        GH.saveScore('sudoku', { won: true, score: finalScore, duration, attempts: this.errors });
        setTimeout(() => {
            GH.celebrate({
                title: 'Grille résolue !',
                art: 'token-book',
                text: `En ${time}, ${this.errors} erreur${this.errors > 1 ? 's' : ''} : ${finalScore} points.`,
                actions: daily
                    ? '<a class="btn btn-primary" href="/?page=daily">Classement du jour</a>'
                    : '<button class="btn btn-primary" data-close>Continuer</button>',
            });
        }, 400);
    }

    startTimer() {
        if (this.timer.interval) clearInterval(this.timer.interval);
        this.timer.start = Date.now();
        const el = document.getElementById('timer-info');

        this.timer.interval = setInterval(() => {
            const delta = Math.floor((Date.now() - this.timer.start) / 1000);
            const mins = Math.floor(delta / 60);
            const secs = delta % 60;
            el.textContent = `${mins}:${secs.toString().padStart(2, '0')}`;
        }, 1000);
    }
}