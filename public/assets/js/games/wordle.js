/**
 * Gaming Hub - Wordle
 * Partie libre : le mot est tiré ici et les couleurs calculées localement.
 * Défi du jour : le mot reste sur le serveur (api/daily.php), qui renvoie les couleurs de chaque essai,
 * garde la partie en cours (reprise au rechargement) et n'envoie le mot qu'à la fin.
 */

class Wordle {
    constructor() {
        // Config
        this.MAX_ATTEMPTS = 6;
        this.WORD_LENGTH = 5;
        this.WORDS = []; // Sera rempli par le JSON

        // État du jeu
        this.targetWord = '';
        this.currentRow = 0;
        this.currentTile = 0;
        this.gameOver = false;
        this.grid = Array(6).fill('').map(() => Array(5).fill('')); // Matrice des lettres
        this.isAnimating = false;

        // Lancement
        this.init();
    }

    async init() {
        // 1. Chargement du dictionnaire
        await this.loadDictionary();

        // 2. Setup UI
        this.createGrid();
        this.createKeyboard();
        this.setupInputs();

        // 3. Démarrage
        this.startNewGame();
        if (this.isDaily()) await this.resumeDaily();
    }

    async loadDictionary() {
        try {
            // On essaie de charger le fichier JSON
            const response = await fetch('/assets/data/words_fr_5.json');
            if (!response.ok) throw new Error("Fichier JSON introuvable");
            this.WORDS = await response.json();
            console.log(`📚 Dictionnaire chargé : ${this.WORDS.length} mots`);
        } catch (e) {
            console.warn("⚠️ Erreur chargement dictionnaire, utilisation backup secours.");
            // Liste de secours minuscule si le JSON plante
            this.WORDS = ['JOUER', 'AVOIR', 'MONDE', 'PORTS', 'SALUT'];
        }
    }

    startNewGame() {
        // Reset variables
        this.currentRow = 0;
        this.currentTile = 0;
        this.gameOver = false;
        this.isAnimating = false;
        this.grid = Array(6).fill('').map(() => Array(5).fill(''));

        this.startedAt = Date.now();
        this.dailyResult = null;

        // Choix du mot (en défi du jour, il reste sur le serveur jusqu'à la fin de la partie)
        if (this.isDaily()) {
            this.targetWord = '';
        } else if (this.WORDS.length > 0) {
            this.targetWord = this.WORDS[Math.floor(Math.random() * this.WORDS.length)].toUpperCase();
            // Retirer les accents pour la comparaison (optionnel si JSON déjà propre)
            this.targetWord = this.normalize(this.targetWord);
        }

        // Reset UI
        this.createGrid(); // Vide la grille visuelle
        document.querySelectorAll('.key').forEach(k => {
            k.classList.remove('correct', 'present', 'absent');
        });

        const overlay = document.getElementById('gameOverOverlay');
        if (overlay) overlay.classList.remove('show');
        document.getElementById('message').className = 'message';
    }

    isDaily() {
        return !!(GH.daily && GH.daily.game === 'wordle');
    }

    /** Défi du jour : ouvre ou reprend la partie gardée par le serveur (essais déjà joués, partie finie) */
    async resumeDaily() {
        this.isAnimating = true; // pas de saisie avant la réponse du serveur
        let res;
        try {
            res = await GH.post('/api/daily.php?action=start');
        } catch (e) {
            res = { success: false, error: 'Connexion perdue : recharge la page.' };
        }
        if (!res.success) {
            GH.toast(res.error, { art: 'bottle' }); // la saisie reste bloquée : sans le serveur, pas de défi
            return;
        }

        res.guesses.forEach(({ word, colors }, row) => {
            word.split('').forEach((letter, i) => {
                this.grid[row][i] = letter;
                const tile = document.getElementById(`tile-${row}-${i}`);
                tile.textContent = letter;
                tile.classList.add('filled', colors[i]);
                this.updateKeyboard(letter, colors[i]);
            });
        });
        this.isAnimating = false;

        if (res.finished) {
            // Partie déjà jouée : on la réaffiche, sans effets ni nouvel envoi
            this.gameOver = true;
            this.targetWord = res.word;
            this.showGameOverScreen(res.won, res.attempts);
        } else {
            this.currentRow = res.guesses.length;
            this.currentTile = 0;
        }
    }

    normalize(str) {
        return str.normalize("NFD").replace(/[\u0300-\u036f]/g, "");
    }

    // --- GESTION UI ---

    createGrid() {
        const grid = document.getElementById('grid');
        if (!grid) return;
        grid.innerHTML = '';

        for (let i = 0; i < this.MAX_ATTEMPTS; i++) {
            const row = document.createElement('div');
            row.className = 'row';
            for (let j = 0; j < this.WORD_LENGTH; j++) {
                const tile = document.createElement('div');
                tile.className = 'tile';
                tile.id = `tile-${i}-${j}`;
                row.appendChild(tile);
            }
            grid.appendChild(row);
        }
    }

    createKeyboard() {
        const keyboard = document.getElementById('keyboard');
        if (!keyboard) return;
        keyboard.innerHTML = '';

        const rows = [
            ['A', 'Z', 'E', 'R', 'T', 'Y', 'U', 'I', 'O', 'P'],
            ['Q', 'S', 'D', 'F', 'G', 'H', 'J', 'K', 'L', 'M'],
            ['ENTER', 'W', 'X', 'C', 'V', 'B', 'N', '⌫']
        ];

        rows.forEach(rowKeys => {
            const rowDiv = document.createElement('div');
            rowDiv.className = 'keyboard-row';

            rowKeys.forEach(key => {
                const btn = document.createElement('button');
                btn.textContent = key;
                btn.className = 'key';
                btn.id = `key-${key}`; // Pour le retrouver et le colorier
                if (key.length > 1) btn.classList.add('wide');

                btn.onclick = () => this.handleKey(key);
                rowDiv.appendChild(btn);
            });
            keyboard.appendChild(rowDiv);
        });
    }

    setupInputs() {
        document.addEventListener('keydown', (e) => {
            if (this.gameOver || this.isAnimating) return;

            const key = e.key.toUpperCase();
            if (key === 'ENTER') this.handleKey('ENTER');
            else if (key === 'BACKSPACE') this.handleKey('⌫');
            else if (/^[A-Z]$/.test(key)) this.handleKey(key);
        });
    }

    // --- LOGIQUE JEU ---

    handleKey(key) {
        if (this.gameOver || this.isAnimating) return;

        if (key === 'ENTER') {
            this.submitGuess();
        } else if (key === '⌫') {
            this.deleteLetter();
        } else {
            this.addLetter(key);
        }
    }

    addLetter(letter) {
        if (this.currentTile < this.WORD_LENGTH) {
            this.grid[this.currentRow][this.currentTile] = letter;

            // Mise à jour visuelle
            const tile = document.getElementById(`tile-${this.currentRow}-${this.currentTile}`);
            tile.textContent = letter;
            tile.classList.add('filled');
            GH.sound('click');

            this.currentTile++;
        }
    }

    deleteLetter() {
        if (this.currentTile > 0) {
            this.currentTile--;
            this.grid[this.currentRow][this.currentTile] = '';

            const tile = document.getElementById(`tile-${this.currentRow}-${this.currentTile}`);
            tile.textContent = '';
            tile.classList.remove('filled');
        }
    }

    async submitGuess() {
        if (this.currentTile !== this.WORD_LENGTH) {
            this.showMessage("Mot trop court", "error");
            return;
        }

        const guess = this.grid[this.currentRow].join('');

        // Vérification dictionnaire
        if (!this.WORDS.includes(guess)) {
            this.showMessage("Ce mot n'est pas dans la liste", "error");
            this.shakeRow();
            return;
        }

        // Validation
        this.isAnimating = true;
        if (!this.isDaily()) {
            this.revealRow(guess, this.evaluate(guess));
            return;
        }

        // Défi du jour : le serveur garde le mot et renvoie les couleurs
        let res;
        try {
            res = await GH.post('/api/daily.php?action=guess', { word: guess, day: GH.daily.day });
        } catch (e) {
            res = { success: false, error: 'Connexion perdue, réessaie.', offline: true };
        }
        if (!res.success) {
            this.isAnimating = false;
            this.showMessage(res.error, "error");
            this.shakeRow();
            if (!res.offline) this.reloadIfFinished();
            return;
        }
        if (res.row !== this.currentRow) {
            window.location.reload(); // partie jouée dans un autre onglet : on reprend l'état du serveur
            return;
        }
        this.revealRow(guess, res.colors, res);
    }

    /** Essai refusé par le serveur : si la partie a été finie ailleurs (autre onglet), on recharge pour l'afficher */
    async reloadIfFinished() {
        try {
            const state = await GH.post('/api/daily.php?action=start');
            if (state.success && state.finished) window.location.reload();
        } catch (e) { /* réseau : le message d'erreur suffit */ }
    }

    /** Couleurs d'un essai en partie libre (en défi du jour, c'est le serveur qui les calcule) */
    evaluate(guess) {
        const targetArr = this.targetWord.split('');
        const guessArr = guess.split('');
        const resultColors = Array(5).fill('absent'); // Par défaut gris

        // 1. Passe VERTE (Correct)
        for (let i = 0; i < 5; i++) {
            if (guessArr[i] === targetArr[i]) {
                resultColors[i] = 'correct';
                guessArr[i] = null; // Consommé
                targetArr[i] = null; // Consommé
            }
        }

        // 2. Passe JAUNE (Présent)
        for (let i = 0; i < 5; i++) {
            if (guessArr[i] !== null) { // Si pas déjà vert
                const idx = targetArr.indexOf(guessArr[i]);
                if (idx > -1) {
                    resultColors[i] = 'present';
                    targetArr[idx] = null; // Consommé
                }
            }
        }
        return resultColors;
    }

    /** Révèle un essai ; res = réponse du serveur en défi du jour (fin de partie, mot) */
    revealRow(guess, resultColors, res = null) {
        // 3. Animation et Clavier
        for (let i = 0; i < 5; i++) {
            setTimeout(() => {
                const tile = document.getElementById(`tile-${this.currentRow}-${i}`);
                tile.classList.add(resultColors[i], 'flip');
                GH.sound('card');

                // Mise à jour clavier (seulement si couleur "meilleure")
                const letter = this.grid[this.currentRow][i];
                this.updateKeyboard(letter, resultColors[i]);
            }, i * 300);
        }

        // 4. Fin du tour
        setTimeout(() => {
            this.isAnimating = false;

            if (res && res.finished) {
                this.targetWord = res.word; // le serveur ne l'envoie qu'à la fin
                this.dailyResult = res;
            }
            const won = res ? res.won : guess === this.targetWord;
            const lost = res ? res.finished && !res.won : this.currentRow === this.MAX_ATTEMPTS - 1;

            if (won) {
                this.handleWin();
            } else if (lost) {
                this.handleLoss();
            } else {
                this.currentRow++;
                this.currentTile = 0;
            }
        }, 5 * 300 + 100);
    }

    updateKeyboard(letter, status) {
        const btn = document.getElementById(`key-${letter}`);
        if (!btn) return;

        // On vérifie les classes actuelles
        const isCorrect = btn.classList.contains('correct');
        const isPresent = btn.classList.contains('present');

        // 1. Si la touche est déjà VERTE, on ne touche plus à rien
        if (isCorrect) return;

        // 2. Si le nouveau statut est VERT, on l'applique
        if (status === 'correct') {
            btn.className = 'key correct';
            return;
        }

        // 3. Si la touche est déjà JAUNE, elle ne peut pas devenir grise
        if (isPresent) return;

        // 4. Si la touche est neutre, on applique la couleur (Jaune ou Gris)
        // C'est ici que le gris (absent) sera enfin appliqué !
        btn.classList.add(status);
    }

    showMessage(msg, type) {
        const box = document.getElementById('message');
        box.textContent = msg;
        box.className = `message show ${type}`;
        setTimeout(() => { box.className = 'message'; }, 2000);
    }

    shakeRow() {
        const row = document.querySelectorAll('.row')[this.currentRow];
        row.animate([
            { transform: 'translateX(0)' },
            { transform: 'translateX(-5px)' },
            { transform: 'translateX(5px)' },
            { transform: 'translateX(0)' }
        ], 200);
    }

    // --- FIN DE PARTIE ---

    async handleWin() {
        this.gameOver = true;
        this.showMessage("Magnifique !", "success");
        this.showGameOverScreen(true);
        await this.saveGame(true);
    }

    async handleLoss() {
        this.gameOver = true;
        this.showGameOverScreen(false);
        await this.saveGame(false);
    }

    showGameOverScreen(won, attempts = this.currentRow + 1) {
        setTimeout(() => {
            document.getElementById('gameOverTitle').textContent = won ? 'Mot trouvé !' : 'Le mot a filé…';
            document.getElementById('correctWord').textContent = this.targetWord;
            document.getElementById('attemptsInfo').textContent = won
                ? `en ${attempts} essai${attempts > 1 ? 's' : ''}, chapeau !`
                : 'la prochaine sera la bonne, moussaillon.';
            document.getElementById('gameOverArt').src = GH.asset(won ? 'chest-open' : 'bottle');
            document.getElementById('gameOverOverlay').classList.add('show');
        }, 1500);
    }

    async saveGame(won) {
        // Défi du jour : déjà enregistré par le serveur avec le dernier essai
        if (this.dailyResult) {
            GH.gameOverFx(won, true);
            GH.showResult(this.dailyResult, true);
            return;
        }

        // 10 points par essai économisé, 0 si perdu
        const attempts = this.currentRow + 1;
        const score = won ? (7 - attempts) * 10 : 0;
        const duration = Math.round((Date.now() - this.startedAt) / 1000);

        await GH.saveScore('wordle', { won, score, duration, attempts: won ? attempts : 7 });
    }
}

// Setup global
window.wordleGame = null;
window.newGame = () => {
    if (!window.wordleGame) window.wordleGame = new Wordle();
    else window.wordleGame.startNewGame();
};