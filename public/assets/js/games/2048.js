/**
 * Gaming Hub - 2048 Game Logic
 * Version Finale : Classe Objet + Sauvegarde Debug + Tactile
 */

class Game2048 {
    constructor() {
        this.gridSize = 4;
        this.grid = [];
        this.score = 0;
        this.bestScore = 0;
        this.startTime = 0;
        this.timerInterval = null;

        // Variables tactiles
        this.touchStartX = 0;
        this.touchStartY = 0;
        this.touchEndX = 0;
        this.touchEndY = 0;

        this.init();
    }

    init() {
        // Récupérer le meilleur score affiché dans le HTML
        const bestEl = document.getElementById('bestScore');
        if (bestEl && bestEl.dataset.best) {
            this.bestScore = parseInt(bestEl.dataset.best);
        }

        this.setupInput();
        this.startNewGame();
    }

    startNewGame() {
        // Création grille vide
        this.grid = Array(this.gridSize).fill(null).map(() => Array(this.gridSize).fill(0));
        this.score = 0;
        this.startTime = Date.now();

        this.updateScoreDisplay();
        this.addRandomTile();
        this.addRandomTile();
        this.render();
        this.startTimer();

        // Masquer l'overlay Game Over
        const overlay = document.getElementById('gameOverOverlay');
        if (overlay) overlay.classList.remove('show');
    }

    // --- TIMER ---
    startTimer() {
        this.stopTimer();
        const timeEl = document.getElementById('gameTime');
        if (!timeEl) return;

        this.timerInterval = setInterval(() => {
            const elapsed = Math.floor((Date.now() - this.startTime) / 1000);
            const mins = Math.floor(elapsed / 60);
            const secs = elapsed % 60;
            timeEl.textContent = `${mins}:${secs.toString().padStart(2, '0')}`;
        }, 1000);
    }

    stopTimer() {
        if (this.timerInterval) clearInterval(this.timerInterval);
    }

    // --- LOGIQUE JEU ---
    addRandomTile() {
        const emptyCells = [];
        for (let r = 0; r < this.gridSize; r++) {
            for (let c = 0; c < this.gridSize; c++) {
                if (this.grid[r][c] === 0) emptyCells.push({ r, c });
            }
        }

        if (emptyCells.length > 0) {
            const { r, c } = emptyCells[Math.floor(Math.random() * emptyCells.length)];
            this.grid[r][c] = Math.random() < 0.9 ? 2 : 4;
        }
    }

    render() {
        const gridEl = document.getElementById('grid');
        if (!gridEl) return;

        gridEl.innerHTML = '';

        for (let r = 0; r < this.gridSize; r++) {
            for (let c = 0; c < this.gridSize; c++) {
                const cell = document.createElement('div');
                const val = this.grid[r][c];
                cell.className = `cell tile-${val}`;

                if (val > 0) {
                    cell.textContent = val;
                    cell.classList.add('tile-new');
                }
                gridEl.appendChild(cell);
            }
        }
    }

    // --- CONTROLES ---
    setupInput() {
        // Clavier
        document.addEventListener('keydown', (e) => {
            if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(e.key)) {
                e.preventDefault();
                this.move(e.key.replace('Arrow', '').toLowerCase());
            }
        });

        // Tactile
        const gridEl = document.getElementById('grid');
        if (gridEl) {
            gridEl.addEventListener('touchstart', (e) => {
                this.touchStartX = e.changedTouches[0].screenX;
                this.touchStartY = e.changedTouches[0].screenY;
            }, { passive: false });

            gridEl.addEventListener('touchend', (e) => {
                this.touchEndX = e.changedTouches[0].screenX;
                this.touchEndY = e.changedTouches[0].screenY;
                this.handleTouchMove();
            }, { passive: false });
        }
    }

    handleTouchMove() {
        const dx = this.touchEndX - this.touchStartX;
        const dy = this.touchEndY - this.touchStartY;

        if (Math.abs(dx) < 30 && Math.abs(dy) < 30) return; // Tap ignoré

        if (Math.abs(dx) > Math.abs(dy)) {
            this.move(dx > 0 ? 'right' : 'left');
        } else {
            this.move(dy > 0 ? 'down' : 'up');
        }
    }

    // --- MOUVEMENTS ---
    move(direction) {
        const oldGrid = JSON.stringify(this.grid);

        if (direction === 'left') this.grid = this.slideLeft(this.grid);
        else if (direction === 'right') this.grid = this.slideRight(this.grid);
        else if (direction === 'up') this.grid = this.slideUp(this.grid);
        else if (direction === 'down') this.grid = this.slideDown(this.grid);

        if (JSON.stringify(this.grid) !== oldGrid) {
            const before = this.score;
            this.addRandomTile();
            this.render();
            this.updateScoreDisplay();
            GH.sound(this.score > before ? 'coin' : 'move');

            if (this.isGameOver()) {
                this.endGame();
            }
        }
    }

    slideRow(row) {
        let arr = row.filter(val => val);
        let missing = this.gridSize - arr.length;
        let zeros = Array(missing).fill(0);
        arr = arr.concat(zeros);

        for (let i = 0; i < this.gridSize - 1; i++) {
            if (arr[i] !== 0 && arr[i] === arr[i + 1]) {
                arr[i] *= 2;
                this.score += arr[i];
                arr[i + 1] = 0;
            }
        }

        arr = arr.filter(val => val);
        missing = this.gridSize - arr.length;
        zeros = Array(missing).fill(0);
        return arr.concat(zeros);
    }

    slideLeft(grid) {
        return grid.map(row => this.slideRow(row));
    }

    slideRight(grid) {
        return grid.map(row => {
            let reversed = row.slice().reverse();
            let slid = this.slideRow(reversed);
            return slid.reverse();
        });
    }

    slideUp(grid) {
        let transposed = this.transpose(grid);
        transposed = this.slideLeft(transposed);
        return this.transpose(transposed);
    }

    slideDown(grid) {
        let transposed = this.transpose(grid);
        transposed = this.slideRight(transposed);
        return this.transpose(transposed);
    }

    transpose(matrix) {
        return matrix[0].map((_, colIndex) => matrix.map(row => row[colIndex]));
    }

    // --- SCORES & FIN ---
    updateScoreDisplay() {
        const scoreEl = document.getElementById('score');
        if (scoreEl) scoreEl.textContent = this.score;

        if (this.score > this.bestScore) {
            this.bestScore = this.score;
            const bestEl = document.getElementById('bestScore');
            if (bestEl) bestEl.textContent = this.bestScore;
        }
    }

    isGameOver() {
        for (let r = 0; r < this.gridSize; r++) {
            for (let c = 0; c < this.gridSize; c++) {
                if (this.grid[r][c] === 0) return false;
                if (c < this.gridSize - 1 && this.grid[r][c] === this.grid[r][c + 1]) return false;
                if (r < this.gridSize - 1 && this.grid[r][c] === this.grid[r + 1][c]) return false;
            }
        }
        return true;
    }

    async endGame() {
        this.stopTimer();
        const duration = Math.floor((Date.now() - this.startTime) / 1000);

        const overlay = document.getElementById('gameOverOverlay');
        const finalScoreEl = document.getElementById('finalScore');
        if (finalScoreEl) finalScoreEl.textContent = this.score;
        if (overlay) overlay.classList.add('show');

        await this.saveGame(this.score, duration);
    }

    async saveGame(score, duration) {
        // Victoire = la tuile 2048 a été atteinte (et non un score de 2048 points)
        const won = this.grid.some(row => row.some(v => v >= 2048));
        await GH.saveScore('2048', { score, duration, won });
    }
}



// --- INITIALISATION GLOBALE ---
window.game2048 = null;

// Cette fonction est appelée par le bouton HTML "Nouveau"
window.newGame = () => {
    if (!window.game2048) window.game2048 = new Game2048();
    else window.game2048.startNewGame();
};

// Lancement au chargement de la page
document.addEventListener('DOMContentLoaded', () => {
    // On vérifie qu'on est bien sur la page 2048
    if (document.getElementById('grid')) {
        window.newGame();
    }
});