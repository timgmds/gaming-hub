class Bataille {
    constructor() {
        this.size = 10;
        this.ships = [5, 4, 3, 3, 2]; // Taille des bateaux
        this.pGrid = [];
        this.cGrid = [];
        this.phase = 'setup'; // setup, playing, end
        this.init();
    }

    init() {
        this.pGrid = this.createGrid();
        this.cGrid = this.createGrid();
        this.phase = 'setup';
        this.cpuTurn = false;
        document.getElementById('bn-msg').innerText = "Placez vos bateaux (Aléatoire pour l'instant)";
        this.randomizeShips(true); // Auto pour le CPU
        this.render();
    }

    createGrid() {
        // Un objet distinct par case (Array.fill avec un objet partageait la même référence partout)
        return Array.from({ length: this.size }, () =>
            Array.from({ length: this.size }, () => ({ hasShip: false, hit: false, shipId: -1 })));
    }

    randomizeShips(isCpu = false) {
        const grid = isCpu ? this.cGrid : this.pGrid;
        // Reset
        if (!isCpu && this.phase === 'playing' && this.pGrid.some(row => row.some(cell => cell.hit))) return; // pas en pleine partie
        for(let r=0; r<10; r++) for(let c=0; c<10; c++) { grid[r][c].hasShip=false; grid[r][c].shipId=-1; grid[r][c].hit=false; }

        let shipId = 0;
        this.ships.forEach(len => {
            let placed = false;
            while(!placed) {
                const r = Math.floor(Math.random()*10);
                const c = Math.floor(Math.random()*10);
                const dir = Math.random() > 0.5; // Horizontal/Vertical
                if(this.canPlace(grid, r, c, len, dir)) {
                    this.place(grid, r, c, len, dir, shipId++);
                    placed = true;
                }
            }
        });
        if(!isCpu) {
            this.phase = 'playing';
            this.startTime = Date.now();
            document.getElementById('bn-msg').innerText = "À l'attaque ! Cliquez sur la grille ennemie.";
            this.render();
        }
    }

    canPlace(grid, r, c, len, dir) {
        for(let i=0; i<len; i++) {
            const nr = r + (dir?0:i), nc = c + (dir?i:0);
            if(nr>=10 || nc>=10 || grid[nr][nc].hasShip) return false;
        }
        return true;
    }

    place(grid, r, c, len, dir, id) {
        for(let i=0; i<len; i++) {
            const nr = r + (dir?0:i), nc = c + (dir?i:0);
            grid[nr][nc].hasShip = true;
            grid[nr][nc].shipId = id;
        }
    }

    fire(r, c) {
        if(this.phase !== 'playing' || this.cpuTurn || this.cGrid[r][c].hit) return;

        // Tir Joueur
        this.cGrid[r][c].hit = true;
        const hit = this.cGrid[r][c].hasShip;

        if(!hit) {
            document.getElementById('bn-msg').innerText = "Plouf ! L'ennemi riposte…";
            GH.sound('splash');
            this.cpuTurn = true;
            setTimeout(() => this.cpuFire(), 800);
        } else {
            document.getElementById('bn-msg').innerText = 'Touché ! Tire encore !';
            GH.sound('boom');
            if(this.checkWin(this.cGrid)) this.endGame(true);
        }
        this.render();
    }

    cpuFire() {
        if (this.phase !== 'playing') { this.cpuTurn = false; return; }
        let r, c;
        do {
            r = Math.floor(Math.random()*10);
            c = Math.floor(Math.random()*10);
        } while(this.pGrid[r][c].hit);

        this.pGrid[r][c].hit = true;
        if(this.pGrid[r][c].hasShip) {
            GH.sound('boom');
            if(this.checkWin(this.pGrid)) this.endGame(false);
            else setTimeout(() => this.cpuFire(), 800); // Rejoue si touche
        } else {
            document.getElementById('bn-msg').innerText = 'À toi de tirer !';
            GH.sound('splash');
            this.cpuTurn = false;
        }
        this.render();
    }

    checkWin(grid) {
        return !grid.some(row => row.some(cell => cell.hasShip && !cell.hit));
    }

    render() {
        this.drawGrid('cpu-grid', this.cGrid, true); // true = hide ships
        this.drawGrid('player-grid', this.pGrid, false);
    }

    drawGrid(id, grid, hide) {
        const div = document.getElementById(id);
        div.innerHTML = '';
        for(let r=0; r<10; r++) {
            for(let c=0; c<10; c++) {
                const cell = document.createElement('div');
                const d = grid[r][c];
                let cls = 'bn-cell';
                if(d.hit) cls += d.hasShip ? ' hit' : ' miss';
                else if(d.hasShip && !hide) cls += ' ship';

                cell.className = cls;
                if(hide) cell.onclick = () => this.fire(r, c);
                div.appendChild(cell);
            }
        }
    }

    async endGame(won) {
        this.phase = 'end';
        const duration = Math.floor((Date.now() - (this.startTime || Date.now())) / 1000);
        document.getElementById('bn-msg').innerText = won ? 'Flotte ennemie au fond !' : 'Ta flotte a sombré…';
        this.render();
        GH.saveScore('bataille', { won, score: won ? 1000 : 0, duration });
        setTimeout(() => GH.celebrate({
            won,
            art: won ? 'chest-open' : 'ship',
            title: won ? 'Victoire navale !' : 'Par le fond…',
            text: won ? 'Leur flotte repose avec les poissons.' : "L'ennemi a été plus rapide cette fois.",
            actions: '<button class="btn btn-primary" data-close onclick="bnGame.init()">Nouvelle bataille</button>',
        }), 700);
    }
}
window.bnGame = new Bataille();