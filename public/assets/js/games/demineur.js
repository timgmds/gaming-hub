/**
 * Gaming Hub - Démineur
 * Double clic (ou clic sur un chiffre) = « chord » : ouvre les voisines si les drapeaux sont posés.
 * Défi du jour : grille 16×16 identique pour tous (graine commune), ouverture de départ imposée.
 */

const MINE_STYLE = {
    hidden: 'background: var(--paper-3); box-shadow: inset 2px 2px 0 #fffaf0, inset -2px -2px 0 #c9ad85; border: 1px solid rgba(43,29,20,.35);',
    open: 'background: #e8d3ad; box-shadow: none; border: 1px solid rgba(43,29,20,.18);',
};
const NUMBER_COLORS = ['', '#24525c', '#4d7a3c', '#b8322a', '#1c3a43', '#8c2219', '#2c8a8a', '#2b1d14', '#7a6350'];

function fmtTime(sec) {
    return `${Math.floor(sec / 60)}:${String(sec % 60).padStart(2, '0')}`;
}

class Demineur {
    constructor(rows = 9, cols = 9, mines = 10) {
        this.rows = rows;
        this.cols = cols;
        this.minesCount = mines;

        this.grid = [];
        this.revealed = [];
        this.flagged = [];
        this.cells = [];
        this.gameOver = false;
        this.flagMode = false; // Mobile toggle

        this.timer = {
            start: 0,
            end: 0,
            interval: null,
            running: false
        };

        this.init();
    }

    init() {
        this.setupUI();
        this.startNewGame();
    }

    // --- UI & GRILLE ---
    setupUI() {
        const container = document.getElementById('game-container');
        if (!container) return;

        container.innerHTML = '';

        const maxWidth = document.getElementById('game-wrapper')?.offsetWidth || window.innerWidth;
        const sizeByWidth = Math.floor((maxWidth - 40) / this.cols);
        const cellSize = Math.min(40, Math.max(20, sizeByWidth));

        container.style.cssText = `
            display: grid;
            grid-template-columns: repeat(${this.cols}, ${cellSize}px);
            gap: 2px;
            margin: 0 auto;
            width: fit-content;
            user-select: none;
        `;

        this.cells = [];

        for (let r = 0; r < this.rows; r++) {
            const rowArr = [];
            for (let c = 0; c < this.cols; c++) {
                const cell = document.createElement('div');
                cell.id = `cell-${r}-${c}`;
                cell.className = 'mine-cell';
                cell.style.cssText = `
                    width: ${cellSize}px;
                    height: ${cellSize}px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-family: var(--font-title);
                    font-weight: 900;
                    font-size: ${cellSize * 0.62}px;
                    cursor: pointer;
                    border-radius: 4px;
                    ${MINE_STYLE.hidden}
                `;

                // CLIC GAUCHE / TOUCH
                cell.onclick = () => this.handleLeftClick(r, c);

                // CLIC DROIT (Drapeau)
                cell.oncontextmenu = (e) => { e.preventDefault(); this.handleRightClick(r, c); };

                // DOUBLE CLIC (CHORD) - C'est ici que ça se passe !
                cell.ondblclick = (e) => { e.preventDefault(); this.handleChord(r, c); };

                container.appendChild(cell);
                rowArr.push(cell);
            }
            this.cells.push(rowArr);
        }

        this.setupMobileControls();
    }

    // --- GESTION DU CHORD (La fonctionnalité demandée) ---
    handleChord(r, c) {
        if (this.gameOver || !this.revealed[r][c]) return;

        const val = this.grid[r][c];
        // On ne fait rien sur une case vide ou une mine (impossible normalement)
        if (val <= 0) return;

        // 1. Compter les drapeaux autour
        let flagsAround = 0;
        for (let i = -1; i <= 1; i++) {
            for (let j = -1; j <= 1; j++) {
                const nr = r + i, nc = c + j;
                if (this.isValid(nr, nc) && this.flagged[nr][nc]) {
                    flagsAround++;
                }
            }
        }

        // 2. Si le nombre de drapeaux correspond au chiffre
        if (flagsAround === val) {
            // On révèle toutes les cases non marquées autour
            for (let i = -1; i <= 1; i++) {
                for (let j = -1; j <= 1; j++) {
                    const nr = r + i, nc = c + j;
                    if (this.isValid(nr, nc) && !this.flagged[nr][nc] && !this.revealed[nr][nc]) {
                        this.reveal(nr, nc);
                    }
                }
            }
        } else {
            // Feedback visuel optionnel : faire clignoter si pas assez de drapeaux
            const cell = this.cells[r][c];
            cell.animate([{ opacity: 0.5 }, { opacity: 1 }], 100);
        }
    }

    isValid(r, c) {
        return r >= 0 && r < this.rows && c >= 0 && c < this.cols;
    }

    // --- JEU STANDARD ---
    startNewGame() {
        const makeGrid = (v) => Array.from({ length: this.rows }, () => Array(this.cols).fill(v));
        this.grid = makeGrid(0);
        this.revealed = makeGrid(false);
        this.flagged = makeGrid(false);

        this.gameOver = false;
        this.firstClick = true;
        this.stopTimer();
        this.timer.start = 0;

        this.cells.forEach(row => row.forEach(cell => {
            cell.textContent = '';
            cell.style.cssText += MINE_STYLE.hidden;
            cell.style.color = '';
        }));

        this.updateCounter();
        const tInfo = document.getElementById('timer-info');
        if (tInfo) tInfo.textContent = '0:00';

        // Défi du jour : grille imposée par la graine, et même ouverture pour tout le monde
        if (this.isDaily()) {
            this.rand = GH.seeded(GH.daily.seed);
            this.placeMines(-10, -10);
            this.firstClick = false;
            const start = this.dailyOpening();
            if (start) this.reveal(start[0], start[1]);
        }
    }

    isDaily() {
        return !!(GH.daily && GH.daily.game === 'demineur' && this.rows === 16 && this.cols === 16 && this.minesCount === 40);
    }

    /** Case vide la plus proche du centre : point de départ commun du défi du jour */
    dailyOpening() {
        let best = null;
        let bestDist = Infinity;
        for (let r = 0; r < this.rows; r++) {
            for (let c = 0; c < this.cols; c++) {
                if (this.grid[r][c] !== 0) continue;
                const d = (r - 7.5) ** 2 + (c - 7.5) ** 2;
                if (d < bestDist) { bestDist = d; best = [r, c]; }
            }
        }
        return best;
    }

    handleLeftClick(r, c) {
        if (this.gameOver || this.flagged[r][c]) return;

        // Sur mobile, le double tap est dur, on peut utiliser le flagMode pour chord si on clique sur un nombre révélé
        if (this.revealed[r][c]) {
            this.handleChord(r, c);
            return;
        }

        if (this.flagMode) {
            this.toggleFlag(r, c);
            return;
        }

        if (this.firstClick) {
            this.placeMines(r, c);
            this.firstClick = false;
        }
        if (!this.timer.running && !this.gameOver) this.startTimer();
        GH.sound('click');

        this.reveal(r, c);
    }

    handleRightClick(r, c) {
        if (!this.gameOver && !this.revealed[r][c]) {
            this.toggleFlag(r, c);
        }
    }

    toggleFlag(r, c) {
        this.flagged[r][c] = !this.flagged[r][c];
        const cell = this.cells[r][c];
        cell.textContent = this.flagged[r][c] ? '🏴‍☠️' : '';
        GH.sound('move');
        this.updateCounter();
    }

    reveal(r, c) {
        if (!this.isValid(r, c) || this.revealed[r][c] || this.flagged[r][c]) return;

        this.revealed[r][c] = true;
        const cell = this.cells[r][c];
        const val = this.grid[r][c];

        cell.style.cssText += MINE_STYLE.open;

        if (val === -1) {
            cell.textContent = '💥';
            cell.style.background = 'var(--red)';
            GH.sound('boom');
            this.endGame(false);
        } else if (val > 0) {
            cell.textContent = val;
            cell.style.color = NUMBER_COLORS[val] || 'black';
            if (this.checkWin()) this.endGame(true);
        } else {
            for (let i = -1; i <= 1; i++) {
                for (let j = -1; j <= 1; j++) {
                    this.reveal(r + i, c + j);
                }
            }
            if (this.checkWin()) this.endGame(true);
        }
    }

    placeMines(avoidR, avoidC) {
        let minesPlaced = 0;
        const rand = this.rand || Math.random;
        while (minesPlaced < this.minesCount) {
            const r = Math.floor(rand() * this.rows);
            const c = Math.floor(rand() * this.cols);

            if (this.grid[r][c] !== -1 && (Math.abs(r - avoidR) > 1 || Math.abs(c - avoidC) > 1)) {
                this.grid[r][c] = -1;
                minesPlaced++;

                for (let i = -1; i <= 1; i++) {
                    for (let j = -1; j <= 1; j++) {
                        const nr = r + i, nc = c + j;
                        if (this.isValid(nr, nc) && this.grid[nr][nc] !== -1) {
                            this.grid[nr][nc]++;
                        }
                    }
                }
            }
        }
    }

    checkWin() {
        let revealedCount = 0;
        for (let r = 0; r < this.rows; r++) {
            for (let c = 0; c < this.cols; c++) {
                if (this.revealed[r][c]) revealedCount++;
            }
        }
        return revealedCount === (this.rows * this.cols - this.minesCount);
    }

    updateCounter() {
        const flags = this.flagged.flat().filter(Boolean).length;
        const el = document.getElementById('mine-info');
        if (el) el.textContent = this.minesCount - flags;
    }

    // --- TIMER ---
    startTimer() {
        if (this.timer.running) return;
        this.timer.start = Date.now();
        this.timer.running = true;

        const timerEl = document.getElementById('timer-info');
        if (timerEl) {
            clearInterval(this.timer.interval);
            this.timer.interval = setInterval(() => {
                const delta = Math.floor((Date.now() - this.timer.start) / 1000);
                const mins = Math.floor(delta / 60);
                const secs = delta % 60;
                timerEl.textContent = `${mins}:${secs.toString().padStart(2, '0')}`;
            }, 1000);
        }
    }

    stopTimer() {
        this.timer.end = Date.now();
        this.timer.running = false;
        clearInterval(this.timer.interval);
    }

    getDuration() {
        const end = this.timer.running ? Date.now() : this.timer.end;
        return Math.floor((end - this.timer.start) / 1000);
    }

    // --- FIN ---
    async endGame(won) {
        this.gameOver = true;
        this.stopTimer();

        // Révélation de la grille
        for (let r = 0; r < this.rows; r++) {
            for (let c = 0; c < this.cols; c++) {
                const cell = this.cells[r][c];
                if (this.grid[r][c] === -1 && !this.flagged[r][c]) {
                    if (cell.textContent !== '💥') cell.textContent = won ? '🏴‍☠️' : '☠️';
                    if (!won && cell.textContent !== '💥') cell.style.background = '#e9b8a6';
                } else if (this.flagged[r][c] && this.grid[r][c] !== -1) {
                    cell.textContent = '❌';
                }
            }
        }

        // --- CALCUL DU SCORE (V2) ---
        const duration = this.getDuration();
        let difficulty = 'custom';
        let basePoints = 0;

        if ((this.rows === 9 || this.rows === 8) && (this.cols === 9 || this.cols === 8) && this.minesCount === 10) {
            difficulty = 'easy'; basePoints = 1000;
        } else if (this.rows === 16 && this.cols === 16 && this.minesCount === 40) {
            difficulty = 'medium'; basePoints = 5000;
        } else if ((this.rows === 16 && this.cols === 30 && this.minesCount === 99) || (this.rows === 30 && this.cols === 16 && this.minesCount === 99)) {
            difficulty = 'hard'; basePoints = 10000;
        }

        // Sauvegarde uniquement si ce n'est pas une partie personnalisée
        if (difficulty !== 'custom') {
            let finalScore = 0;
            if (won) {
                // Formule : Base - (Temps * 2). Minimum 10 points.
                finalScore = Math.max(10, basePoints - (duration * 2));
            }

            await GH.saveScore('demineur', { won, score: finalScore, duration });
        } else {
            console.log("ℹ️ Mode personnalisé : Pas de sauvegarde du score.");
        }

        const daily = this.isDaily();
        setTimeout(() => {
            GH.celebrate({
                won,
                art: won ? 'chest-open' : 'lantern',
                title: won ? 'Cale déminée !' : 'Kaboum !',
                text: won ? `Tout est sauf en ${fmtTime(duration)}.` : 'La poudre a parlé… la prochaine sera la bonne.',
                actions: daily
                    ? '<a class="btn btn-primary" href="/?page=daily">Classement du jour</a>'
                    : '<button class="btn btn-primary" data-close id="mine-replay">Rejouer</button>',
            });
            document.getElementById('mine-replay')?.addEventListener('click', () => this.startNewGame());
        }, 700);
    }

    // --- MOBILE CONTROLS ---
    setupMobileControls() {
        if (document.getElementById('mobile-controls')) return;
        const wrapper = document.getElementById('game-wrapper');
        if (wrapper) {
            const div = document.createElement('div');
            div.id = 'mobile-controls';
            div.className = 'pills';
            div.style.justifyContent = 'center';
            div.innerHTML = `
                <button id="btn-dig" class="pill active">⛏️ Fouiller</button>
                <button id="btn-flag" class="pill">🏴‍☠️ Drapeau</button>
            `;
            wrapper.after(div);

            const dig = document.getElementById('btn-dig');
            const flag = document.getElementById('btn-flag');
            dig.onclick = () => { this.flagMode = false; dig.classList.add('active'); flag.classList.remove('active'); };
            flag.onclick = () => { this.flagMode = true; flag.classList.add('active'); dig.classList.remove('active'); };
        }
    }

    setGridSize(r, c, m) {
        this.rows = r;
        this.cols = c;
        this.minesCount = m;
        this.setupUI();
        this.startNewGame();
    }
}

// --- GLOBALS ---
window.demineurGame = null;

window.newGame = () => {
    if (window.demineurGame) window.demineurGame.startNewGame();
    else window.demineurGame = new Demineur();
};

window.changeDifficulty = (level) => {
    if (!window.demineurGame) window.demineurGame = new Demineur();

    switch (level) {
        case 'easy': window.demineurGame.setGridSize(9, 9, 10); break;
        case 'medium': window.demineurGame.setGridSize(16, 16, 40); break;
        case 'hard': window.demineurGame.setGridSize(30, 16, 99); break;
        case 'custom': window.customGame(); break;
    }
};

window.customGame = () => {
    const r = parseInt(prompt("Lignes (Min 5, Max 30):", 10));
    const c = parseInt(prompt("Colonnes (Min 5, Max 30):", 10));
    if (r && c) {
        const maxMines = Math.floor(r * c * 0.85);
        const m = parseInt(prompt(`Mines (Max ${maxMines}):`, Math.floor(r * c * 0.15)));
        if (m) window.demineurGame?.setGridSize(r, c, m);
    }
};

// Init auto
document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('game-container')) {
        window.demineurGame = GH.daily && GH.daily.game === 'demineur' ? new Demineur(16, 16, 40) : new Demineur(9, 9, 10);
    }
});