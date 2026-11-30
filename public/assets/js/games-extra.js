// =========================================================================
// games-extra.js — 14 nouveaux mini-jeux du Casino Veldra.
//
// Ce module est chargé APRÈS games.js (type="module") et utilise les
// fonctions utilitaires partagées exposées via window.GamesShared.
// Il enregistre ses animations dans window.GamesExtra afin que games.js
// puisse les créer (notamment via switchTo → getAnimation).
//
// Jeux couverts :
//   video_poker, baccarat, sic_bo, dragon_tiger, limbo, tower,
//   dice_ou, rps, memory, bingo, coin_pusher, jackpot, battle, tournament
// =========================================================================

const { getAnimation, playGame, updateBalance, showResult, showPending, showResultWithCost, clearResult, disableForm } = window.GamesShared;

const EXTRA = {};

// -------------------------------------------------------------------------
// Utilitaires de dessin partagés
// -------------------------------------------------------------------------

function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
}

const SUIT_SYMBOL = ['♠', '♥', '♦', '♣'];
const SUIT_COLOR = ['#ffffff', '#e04545', '#e04545', '#ffffff'];
const SUIT_LABEL = ['pique', 'cœur', 'carreau', 'trèfle'];

function cardValueLabel(v) {
    const names = { 1: 'A', 11: 'J', 12: 'Q', 13: 'K' };
    return names[v] ?? String(v);
}

function drawCard(ctx, x, y, w, h, card) {
    // card : 'value-suit' (ex: '13-0') ou nombre brut (1-13)
    roundRect(ctx, x, y, w, h, 8);
    ctx.fillStyle = '#f7f4ec';
    ctx.fill();
    ctx.strokeStyle = '#3a3a4c';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    if (card === undefined || card === null) {
        // Dos de carte
        ctx.fillStyle = '#2d5da8';
        roundRect(ctx, x + 5, y + 5, w - 10, h - 10, 5);
        ctx.fill();
        ctx.strokeStyle = '#d4a040';
        ctx.lineWidth = 2;
        ctx.stroke();
        ctx.strokeStyle = '#d4a040';
        ctx.beginPath();
        ctx.moveTo(x + 5, y + 5);
        ctx.lineTo(x + w - 5, y + h - 5);
        ctx.moveTo(x + w - 5, y + 5);
        ctx.lineTo(x + 5, y + h - 5);
        ctx.stroke();
        return;
    }

    let value;
    let suit;
    if (typeof card === 'string') {
        const parts = card.split('-');
        value = parseInt(parts[0], 10);
        suit = parseInt(parts[1], 10);
    } else {
        value = card;
        suit = value % 4; // approximation pour les mains brutes
    }
    suit = suit % 4;

    ctx.fillStyle = SUIT_COLOR[suit];
    ctx.font = 'bold 18px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(cardValueLabel(value), x + w / 2, y + h / 2 - 10);
    ctx.font = '26px sans-serif';
    ctx.fillText(SUIT_SYMBOL[suit], x + w / 2, y + h / 2 + 14);
}

function fmtMult(m) {
    return '×' + String(m).replace('.', ',');
}

// =========================================================================
// 1. Video Poker
// =========================================================================

class VideoPokerAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.phase = 'idle'; // idle | play
        this.cards = null;
        this.keep = [false, false, false, false, false];
        this.callback = null;
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        const cw = 62;
        const ch = 92;
        const gap = 12;
        const total = cw * 5 + gap * 4;
        const startX = (w - total) / 2;
        const y = (h - ch) / 2;

        if (this.phase === 'idle') {
            ctx.fillStyle = '#d4a040';
            ctx.font = 'bold 15px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('VIDEO POKER', w / 2, 28);
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('5 cartes · gardez les fortes · tirez', w / 2, h - 20);
            for (let i = 0; i < 5; i++) {
                drawCard(ctx, startX + i * (cw + gap), y, cw, ch, null);
            }
            return;
        }

        // Phase de jeu : cartes visibles + indicateurs de garde
        if (!this.cards) return;
        for (let i = 0; i < 5; i++) {
            const x = startX + i * (cw + gap);
            drawCard(ctx, x, y, cw, ch, this.cards[i]);
            if (this.keep[i]) {
                ctx.fillStyle = '#50b050';
                roundRect(ctx, x + 4, y + 4, cw - 8, 18, 5);
                ctx.fill();
                ctx.fillStyle = '#ffffff';
                ctx.font = 'bold 11px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText('GARDÉE', x + cw / 2, y + 13);
            }
        }
    }

    start(cards) {
        this.phase = 'play';
        this.cards = cards;
        this.keep = [false, false, false, false, false];
        this.bindClicks();
        this.draw();
    }

    bindClicks() {
        const cw = 62;
        const ch = 92;
        const gap = 12;
        const w = this.canvas.width;
        const total = cw * 5 + gap * 4;
        const startX = (w - total) / 2;
        const y = (this.canvas.height - ch) / 2;

        this.canvas.onclick = (e) => {
            if (this.phase !== 'play') return;
            const rect = this.canvas.getBoundingClientRect();
            const px = (e.clientX - rect.left) * (w / rect.width);
            const py = (e.clientY - rect.top) * (this.canvas.height / rect.height);
            if (py < y || py > y + ch) return;
            const idx = Math.floor((px - startX) / (cw + gap));
            if (idx < 0 || idx > 4) return;
            this.keep[idx] = !this.keep[idx];
            this.draw();
        };
    }

    play(data, callback) {
        this.callback = callback;
        const hand = data.hand ?? [];
        if (this.phase !== 'play') {
            this.start(hand);
        } else {
            this.cards = hand;
            this.draw();
        }
        // Révéler la main finale après un court délai
        setTimeout(() => {
            if (this.callback) this.callback();
        }, 600);
    }

    showResult(multiplier, handName) {
        const { ctx } = this;
        ctx.fillStyle = multiplier > 0 ? '#50b050' : '#c0202a';
        ctx.font = 'bold 18px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(handName + ' ×' + multiplier, this.canvas.width / 2, 20);
    }
}

// =========================================================================
// 2. Baccarat
// =========================================================================

class BaccaratAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 16px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('BACCARAT', w / 2, 24);

        const cw = 44;
        const ch = 66;
        const yP = 56;
        const yB = 158;

        ctx.fillStyle = '#8a8a9a';
        ctx.font = 'bold 13px sans-serif';
        ctx.textAlign = 'left';
        ctx.fillText('JOUEUR', 20, yP + 14);
        ctx.fillText('BANQUE', 20, yB + 14);

        const drawRow = (y, cards, total) => {
            for (let i = 0; i < 3; i++) {
                const c = cards && i < cards.length ? cards[i] : null;
                drawCard(ctx, 110 + i * (cw + 10), y, cw, ch, c);
            }
            if (total !== undefined) {
                ctx.fillStyle = '#f0f0f0';
                ctx.font = 'bold 22px sans-serif';
                ctx.textAlign = 'left';
                ctx.fillText(String(total), 110 + 3 * (cw + 10), y + ch / 2);
            }
        };

        if (this.state === 'idle') {
            drawRow(yP, null, null);
            drawRow(yB, null, null);
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('Pariez : Joueur · Banque · Égalité (×8)', w / 2, h - 20);
            return;
        }

        drawRow(yP, this.state.player, this.state.playerTotal);
        drawRow(yB, this.state.bank, this.state.bankTotal);

        const label = this.state.winner === 'joueur' ? 'JOUEUR GAGNE' : (this.state.winner === 'banque' ? 'BANQUE GAGNE' : 'ÉGALITÉ');
        ctx.fillStyle = this.state.winner === 'egalite' ? '#d4a040' : '#50b050';
        ctx.font = 'bold 16px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(label, w / 2, h - 16);
    }

    play(data, callback) {
        this.state = data;
        this.draw();
        setTimeout(() => callback(), 900);
    }
}

// =========================================================================
// 3. Sic Bo
// =========================================================================

class SicBoAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    drawDie(ctx, x, y, s, value) {
        ctx.fillStyle = '#f7f4ec';
        roundRect(ctx, x, y, s, s, 10);
        ctx.fill();
        ctx.strokeStyle = '#3a3a4c';
        ctx.stroke();
        ctx.fillStyle = '#20202e';
        const dot = (dx, dy) => {
            ctx.beginPath();
            ctx.arc(x + s * dx, y + s * dy, s * 0.09, 0, Math.PI * 2);
            ctx.fill();
        };
        const map = {
            1: [[0.5, 0.5]],
            2: [[0.3, 0.3], [0.7, 0.7]],
            3: [[0.3, 0.3], [0.5, 0.5], [0.7, 0.7]],
            4: [[0.3, 0.3], [0.7, 0.3], [0.3, 0.7], [0.7, 0.7]],
            5: [[0.3, 0.3], [0.7, 0.3], [0.5, 0.5], [0.3, 0.7], [0.7, 0.7]],
            6: [[0.3, 0.3], [0.7, 0.3], [0.3, 0.5], [0.7, 0.5], [0.3, 0.7], [0.7, 0.7]],
        };
        for (const [dx, dy] of map[value] ?? []) dot(dx, dy);
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 16px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('SIC BO', w / 2, 26);

        const ds = 62;
        const total = ds * 3 + 20;
        const startX = (w - total) / 2;
        const y = (h - ds) / 2;

        const values = this.state === 'idle' ? [3, 4, 5] : this.state.dice;
        values.forEach((v, i) => {
            this.drawDie(ctx, startX + i * (ds + 10), y, ds, v);
        });

        if (this.state !== 'idle') {
            ctx.fillStyle = '#f0f0f0';
            ctx.font = 'bold 18px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('Somme : ' + this.state.sum, w / 2, h - 22);
        } else {
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('Petit 4-10 ×1,8 · Grand 11-17 ×1,8 · Triples ×30', w / 2, h - 20);
        }
    }

    play(data, callback) {
        // Petite animation : les dés tournent puis se posent
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        const ds = 62;
        const total = ds * 3 + 20;
        const startX = (w - total) / 2;
        const y = (h - ds) / 2;
        let frame = 0;
        const anim = setInterval(() => {
            ctx.clearRect(0, 0, w, h);
            ctx.fillStyle = '#1c1c2a';
            ctx.fillRect(0, 0, w, h);
            ctx.fillStyle = '#d4a040';
            ctx.font = 'bold 16px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('SIC BO', w / 2, 26);
            const rolling = [1 + (frame * 7 + 1) % 6, 1 + (frame * 5 + 2) % 6, 1 + (frame * 3 + 3) % 6];
            rolling.forEach((v, i) => this.drawDie(ctx, startX + i * (ds + 10), y, ds, v));
            frame++;
            if (frame > 14) {
                clearInterval(anim);
                this.state = data;
                this.draw();
                callback();
            }
        }, 50);
    }
}

// =========================================================================
// 4. Dragon Tiger
// =========================================================================

class DragonTigerAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 16px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('DRAGON TIGER', w / 2, 24);

        const cw = 70;
        const ch = 105;
        const y = 60;
        const gap = 30;

        const label = (t, x) => {
            ctx.fillStyle = t === 'dragon' ? '#c0202a' : '#2d5da8';
            ctx.font = 'bold 14px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(t.toUpperCase(), x, y - 14);
        };

        label('dragon', w / 2 - gap / 2 - cw / 2);
        label('tigre', w / 2 + gap / 2 + cw / 2);

        if (this.state === 'idle') {
            drawCard(ctx, w / 2 - gap / 2 - cw / 2, y, cw, ch, null);
            drawCard(ctx, w / 2 + gap / 2 + cw / 2, y, cw, ch, null);
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('La carte la plus haute gagne · Égalité ×8', w / 2, h - 20);
            return;
        }

        const d = this.state.dragon;
        const t = this.state.tiger;
        // Convertir valeur (1-13) en carte affichable
        drawCard(ctx, w / 2 - gap / 2 - cw / 2, y, cw, ch, String(d) + '-0');
        drawCard(ctx, w / 2 + gap / 2 + cw / 2, y, cw, ch, String(t) + '-1');

        const winnerLabel = this.state.winner === 'dragon' ? 'DRAGON GAGNE' : (this.state.winner === 'tiger' ? 'TIGRE GAGNE' : 'ÉGALITÉ');
        ctx.fillStyle = this.state.winner === 'egalite' ? '#d4a040' : '#50b050';
        ctx.font = 'bold 16px sans-serif';
        ctx.fillText(winnerLabel, w / 2, h - 16);
    }

    play(data, callback) {
        this.state = data;
        this.draw();
        setTimeout(() => callback(), 700);
    }
}

// =========================================================================
// 5. Limbo
// =========================================================================

class LimboAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 20px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        if (this.state === 'idle') {
            ctx.fillText('LIMBO', w / 2, h / 2 - 40);
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '13px sans-serif';
            ctx.fillText('Fixez votre cible · ×1,1 à ×100', w / 2, h / 2 + 40);
            return;
        }

        ctx.fillText(fmtMult(this.state.roll), w / 2, h / 2);
        ctx.fillStyle = this.state.win ? '#50b050' : '#c0202a';
        ctx.font = 'bold 14px sans-serif';
        ctx.fillText(this.state.win ? 'GAGNÉ !' : 'PERDU', w / 2, h / 2 + 40);
        ctx.fillStyle = '#8a8a9a';
        ctx.font = '12px sans-serif';
        ctx.fillText('Cible : ' + fmtMult(this.state.target), w / 2, h / 2 + 64);
    }

    play(data, callback) {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        let frame = 0;
        const anim = setInterval(() => {
            ctx.clearRect(0, 0, w, h);
            ctx.fillStyle = '#1c1c2a';
            ctx.fillRect(0, 0, w, h);
            ctx.fillStyle = '#d4a040';
            ctx.font = 'bold 20px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            // Valeur qui défile puis se stabilise
            const progress = Math.min(frame / 20, 1);
            const shown = progress >= 1 ? data.roll : (data.roll * progress + Math.random() * 50);
            ctx.fillText(fmtMult(Math.max(1.01, shown)), w / 2, h / 2);
            frame++;
            if (frame > 22) {
                clearInterval(anim);
                this.state = data;
                this.draw();
                callback();
            }
        }, 50);
    }
}

// =========================================================================
// 6. Tower (interactif, comme Mines)
// =========================================================================

class TowerAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.active = false;
        this.tiles = 3;
        this.currentFloor = 0;
        this.floors = 8;
        this.onTileClick = null;
        this.draw();
    }

    start(data) {
        this.active = true;
        this.tiles = data.tiles ?? 3;
        this.traps = data.traps ?? 1;
        this.floors = data.floors ?? 8;
        this.currentFloor = 0;
        this.revealed = {};
        this.exploded = null;
        this.draw();
        this.bindClicks();
    }

    bindClicks() {
        const w = this.canvas.width;
        const h = this.canvas.height;
        const topH = 34;
        const bottomH = 30;
        const floorH = (h - topH - bottomH) / this.floors;
        const tileW = 54;
        const tileH = floorH - 10;

        this.canvas.onclick = (e) => {
            if (!this.active) return;
            const rect = this.canvas.getBoundingClientRect();
            const px = (e.clientX - rect.left) * (w / rect.width);
            const py = (e.clientY - rect.top) * (h / rect.height);
            const floor = Math.floor((py - topH) / floorH);
            if (floor !== this.currentFloor) return;
            const total = this.tiles * tileW + (this.tiles - 1) * 10;
            const startX = (w - total) / 2;
            const tile = Math.round((px - startX) / (tileW + 10));
            if (tile < 0 || tile >= this.tiles) return;
            if (this.onTileClick) this.onTileClick(tile);
        };
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        const topH = 34;
        const bottomH = 30;
        const floorH = (h - topH - bottomH) / this.floors;
        const tileW = 54;
        const tileH = floorH - 10;

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 14px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        if (!this.active) {
            ctx.fillText('TOWER', w / 2, 20);
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('8 étages · choisissez un niveau', w / 2, h - 18);
            for (let f = 0; f < this.floors; f++) {
                const y = topH + f * floorH;
                ctx.strokeStyle = '#33334a';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(10, y);
                ctx.lineTo(w - 10, y);
                ctx.stroke();
            }
            return;
        }

        for (let f = 0; f < this.floors; f++) {
            const y = topH + f * floorH;
            const total = this.tiles * tileW + (this.tiles - 1) * 10;
            const startX = (w - total) / 2;
            const isCurrent = f === this.currentFloor;

            for (let t = 0; t < this.tiles; t++) {
                const x = startX + t * (tileW + 10);
                const key = f + ':' + t;
                const revealedSafe = this.revealed && this.revealed[key] === true;
                const revealedTrap = this.revealed && this.revealed[key] === 'trap';

                if (revealedTrap || (this.exploded !== null && key === this.exploded)) {
                    ctx.fillStyle = '#c0202a';
                    roundRect(ctx, x, y, tileW, tileH, 6);
                    ctx.fill();
                    ctx.fillStyle = '#ffffff';
                    ctx.font = 'bold 18px sans-serif';
                    ctx.fillText('💣', x + tileW / 2, y + tileH / 2);
                } else if (revealedSafe) {
                    ctx.fillStyle = '#50b050';
                    roundRect(ctx, x, y, tileW, tileH, 6);
                    ctx.fill();
                    ctx.fillStyle = '#ffffff';
                    ctx.font = 'bold 14px sans-serif';
                    ctx.fillText('✓', x + tileW / 2, y + tileH / 2);
                } else {
                    ctx.fillStyle = isCurrent ? '#3a3a5c' : '#2a2a42';
                    roundRect(ctx, x, y, tileW, tileH, 6);
                    ctx.fill();
                    ctx.strokeStyle = isCurrent ? '#d4a040' : '#44445c';
                    ctx.lineWidth = isCurrent ? 2 : 1;
                    ctx.stroke();
                }
            }

            // Indication de l'étage courant
            if (isCurrent) {
                ctx.fillStyle = '#d4a040';
                ctx.font = 'bold 13px sans-serif';
                ctx.textAlign = 'right';
                ctx.fillText('Étage ' + (f + 1), w - 10, y + tileH / 2);
            }
        }

        ctx.fillStyle = '#f0f0f0';
        ctx.font = 'bold 14px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(fmtMult(this.multiplier ?? 1) + ' · ' + this.currentFloor + '/' + this.floors, w / 2, h - 12);
    }

    reveal(tile, isTrap) {
        if (isTrap) {
            this.exploded = this.currentFloor + ':' + tile;
            this.revealed[this.currentFloor + ':' + tile] = 'trap';
        } else {
            this.revealed[this.currentFloor + ':' + tile] = true;
        }
        this.draw();
    }

    advance(floor, multiplier) {
        this.currentFloor = floor;
        this.multiplier = multiplier;
        this.draw();
    }

    revealAll(floorTraps) {
        // Révéler les pièges de tous les étages
        if (!Array.isArray(floorTraps)) return;
        for (let f = 0; f < floorTraps.length; f++) {
            for (const t of floorTraps[f] ?? []) {
                this.revealed[f + ':' + t] = 'trap';
            }
        }
        this.draw();
    }

    end() {
        this.active = false;
        this.canvas.onclick = null;
        this.draw();
    }
}

// =========================================================================
// 7. Dice Over/Under
// =========================================================================

class DiceOuAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        // Barre 0-100
        const barX = 30;
        const barY = h / 2 + 10;
        const barW = w - 60;
        const barH = 16;

        ctx.fillStyle = '#2a2a42';
        roundRect(ctx, barX, barY, barW, barH, 8);
        ctx.fill();

        // Graduations
        ctx.strokeStyle = '#44445c';
        ctx.lineWidth = 1;
        for (let v = 0; v <= 100; v += 10) {
            const x = barX + barW * v / 100;
            ctx.beginPath();
            ctx.moveTo(x, barY + barH + 4);
            ctx.lineTo(x, barY + barH + 10);
            ctx.stroke();
        }

        ctx.fillStyle = '#8a8a9a';
        ctx.font = '10px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('0', barX, barY + barH + 20);
        ctx.fillText('50', barX + barW / 2, barY + barH + 20);
        ctx.fillText('100', barX + barW, barY + barH + 20);

        // Marqueur du seuil
        if (this.state !== 'idle') {
            const t = this.state.threshold;
            const x = barX + barW * t / 100;
            ctx.fillStyle = '#d4a040';
            ctx.beginPath();
            ctx.moveTo(x, barY - 6);
            ctx.lineTo(x - 6, barY - 14);
            ctx.lineTo(x + 6, barY - 14);
            ctx.closePath();
            ctx.fill();

            // Position du tirage
            const r = Math.min(100, Math.max(0, this.state.roll));
            const rx = barX + barW * r / 100;
            ctx.fillStyle = this.state.win ? '#50b050' : '#c0202a';
            ctx.beginPath();
            ctx.arc(rx, barY + barH / 2, 10, 0, Math.PI * 2);
            ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 9px sans-serif';
            ctx.fillText(String(Math.round(this.state.roll)), rx, barY + barH / 2);

            ctx.fillStyle = '#f0f0f0';
            ctx.font = 'bold 16px sans-serif';
            ctx.fillText(this.state.side === 'over' ? 'PLUS' : 'MOINS', w / 2, 30);
        } else {
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('Pariez Plus ou Moins · gain = 0,99 / probabilité', w / 2, 26);
        }
    }

    play(data, callback) {
        this.state = data;
        this.draw();
        setTimeout(() => callback(), 600);
    }
}

// =========================================================================
// 8. Pierre-Feuille-Ciseaux
// =========================================================================

const RPS_SYMBOL = { pierre: '✊', feuille: '✋', ciseaux: '✌️' };

class RpsAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 16px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('PIERRE · FEUILLE · CISEAUX', w / 2, 24);

        const y = h / 2;
        ctx.fillStyle = '#8a8a9a';
        ctx.font = '12px sans-serif';
        ctx.fillText('VOUS', w * 0.25, y - 60);
        ctx.fillText('MAISON', w * 0.75, y - 60);

        if (this.state === 'idle') {
            ctx.font = '56px sans-serif';
            ctx.fillText('✊', w * 0.25, y + 10);
            ctx.fillText('✊', w * 0.75, y + 10);
            return;
        }

        ctx.font = '56px sans-serif';
        ctx.fillText(RPS_SYMBOL[this.state.player], w * 0.25, y + 10);
        ctx.fillText(RPS_SYMBOL[this.state.bot], w * 0.75, y + 10);

        let resultLabel = '';
        let color = '#8a8a9a';
        if (this.state.result === 'win') { resultLabel = 'VICTOIRE !'; color = '#50b050'; }
        else if (this.state.result === 'lose') { resultLabel = 'DÉFAITE'; color = '#c0202a'; }
        else { resultLabel = 'ÉGALITÉ'; color = '#d4a040'; }

        ctx.fillStyle = color;
        ctx.font = 'bold 18px sans-serif';
        ctx.fillText(resultLabel, w / 2, h - 24);
    }

    play(data, callback) {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        let frame = 0;
        const anim = setInterval(() => {
            ctx.clearRect(0, 0, w, h);
            ctx.fillStyle = '#1c1c2a';
            ctx.fillRect(0, 0, w, h);
            ctx.fillStyle = '#d4a040';
            ctx.font = 'bold 16px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('PIERRE · FEUILLE · CISEAUX', w / 2, 24);
            const shake = ['pierre', 'feuille', 'ciseaux'][frame % 3];
            ctx.font = '56px sans-serif';
            ctx.fillText(RPS_SYMBOL[shake], w * 0.25, h / 2 + 10);
            ctx.fillText(RPS_SYMBOL[shake], w * 0.75, h / 2 + 10);
            frame++;
            if (frame > 12) {
                clearInterval(anim);
                this.state = data;
                this.draw();
                callback();
            }
        }, 70);
    }
}

// =========================================================================
// 9. Memory
// =========================================================================

const MEMORY_SYMBOLS = ['🍒', '🍋', '🍇', '🍉', '⭐', '🎲', '🎯', '🏆'];

class MemoryAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.faceUp = [];
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        const cols = 4;
        const rows = 3;
        const cw = 60;
        const ch = 60;
        const gap = 12;
        const totalW = cols * cw + (cols - 1) * gap;
        const totalH = rows * ch + (rows - 1) * gap;
        const startX = (w - totalW) / 2;
        const startY = (h - totalH) / 2 - 8;

        if (this.state === 'idle') {
            ctx.fillStyle = '#d4a040';
            ctx.font = 'bold 15px sans-serif';
            ctx.fillText('MEMORY', w / 2, startY - 14);
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('6 paires · moins de tentatives = plus de gain', w / 2, h - 12);
            for (let i = 0; i < 12; i++) {
                const x = startX + (i % cols) * (cw + gap);
                const y = startY + Math.floor(i / cols) * (ch + gap);
                ctx.fillStyle = '#2d5da8';
                roundRect(ctx, x, y, cw, ch, 8);
                ctx.fill();
                ctx.fillStyle = '#d4a040';
                ctx.font = 'bold 20px sans-serif';
                ctx.fillText('?', x + cw / 2, y + ch / 2);
            }
            return;
        }

        // Partie : révéler toutes les cartes à la fin
        for (let i = 0; i < 12; i++) {
            const x = startX + (i % cols) * (cw + gap);
            const y = startY + Math.floor(i / cols) * (ch + gap);
            const symIdx = this.state.cards[i];
            ctx.fillStyle = '#2d5da8';
            roundRect(ctx, x, y, cw, ch, 8);
            ctx.fill();
            ctx.strokeStyle = '#d4a040';
            ctx.lineWidth = 1;
            ctx.stroke();
            ctx.fillStyle = '#ffffff';
            ctx.font = '26px sans-serif';
            ctx.fillText(MEMORY_SYMBOLS[(symIdx - 1) % MEMORY_SYMBOLS.length], x + cw / 2, y + ch / 2);
        }

        ctx.fillStyle = '#f0f0f0';
        ctx.font = 'bold 14px sans-serif';
        ctx.fillText('Tentatives : ' + this.state.attempts + ' · ' + fmtMult(this.state.multiplier), w / 2, h - 14);
    }

    play(data, callback) {
        this.state = data;
        // Animation : cartes face cachée puis face visible
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        const cols = 4;
        const rows = 3;
        const cw = 60;
        const ch = 60;
        const gap = 12;
        const totalW = cols * cw + (cols - 1) * gap;
        const totalH = rows * ch + (rows - 1) * gap;
        const startX = (w - totalW) / 2;
        const startY = (h - totalH) / 2 - 8;
        let flipped = 0;
        const timer = setInterval(() => {
            const i = flipped;
            if (i >= 12) {
                clearInterval(timer);
                this.state = data;
                this.draw();
                callback();
                return;
            }
            const x = startX + (i % cols) * (cw + gap);
            const y = startY + Math.floor(i / cols) * (ch + gap);
            const symIdx = data.cards[i];
            ctx.fillStyle = '#2d5da8';
            roundRect(ctx, x, y, cw, ch, 8);
            ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.font = '26px sans-serif';
            ctx.fillText(MEMORY_SYMBOLS[(symIdx - 1) % MEMORY_SYMBOLS.length], x + cw / 2, y + ch / 2);
            flipped++;
        }, 120);
    }
}

// =========================================================================
// 10. Bingo
// =========================================================================

class BingoAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        const cols = 5;
        const rows = 5;
        const size = 42;
        const gap = 6;
        const totalW = cols * size + (cols - 1) * gap;
        const totalH = rows * size + (rows - 1) * gap;
        const startX = (w - totalW) / 2;
        const startY = (h - totalH) / 2 + 10;

        const labels = ['B', 'I', 'N', 'G', 'O'];
        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 12px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        for (let c = 0; c < 5; c++) {
            ctx.fillText(labels[c], startX + c * (size + gap) + size / 2, startY - 10);
        }

        const drawnSet = this.state !== 'idle' ? new Set(this.state.drawn) : null;

        for (let r = 0; r < 5; r++) {
            for (let c = 0; c < 5; c++) {
                const x = startX + c * (size + gap);
                const y = startY + r * (size + gap);
                const num = this.state !== 'idle' ? this.state.card[r][c] : 0;
                const isCenter = r === 2 && c === 2;

                if (drawnSet && drawnSet.has(num)) {
                    ctx.fillStyle = '#50b050';
                } else if (isCenter) {
                    ctx.fillStyle = '#d4a040';
                } else {
                    ctx.fillStyle = '#2a2a42';
                }
                roundRect(ctx, x, y, size, size, 6);
                ctx.fill();

                if (isCenter) {
                    ctx.fillStyle = '#1c1c2a';
                    ctx.font = 'bold 16px sans-serif';
                    ctx.fillText('★', x + size / 2, y + size / 2);
                } else if (num > 0) {
                    ctx.fillStyle = '#ffffff';
                    ctx.font = 'bold 13px sans-serif';
                    ctx.fillText(String(num), x + size / 2, y + size / 2);
                }
            }
        }

        if (this.state === 'idle') {
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('30 numéros tirés · complétez une ligne', w / 2, h - 12);
        } else if (this.state.bingo_row >= 0) {
            ctx.fillStyle = '#50b050';
            ctx.font = 'bold 15px sans-serif';
            ctx.fillText('BINGO ligne ' + (this.state.bingo_row + 1) + ' en ' + this.state.bingo_draws + ' tirages · ' + fmtMult(this.state.multiplier), w / 2, h - 12);
        } else {
            ctx.fillStyle = '#c0202a';
            ctx.font = 'bold 14px sans-serif';
            ctx.fillText('Aucune ligne — perdu', w / 2, h - 12);
        }
    }

    play(data, callback) {
        this.state = data;
        this.draw();
        setTimeout(() => callback(), 900);
    }
}

// =========================================================================
// 11. Coin Pusher
// =========================================================================

class CoinPusherAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        // Plateau
        ctx.fillStyle = '#2a2a42';
        roundRect(ctx, 20, 60, w - 40, 80, 10);
        ctx.fill();
        ctx.strokeStyle = '#d4a040';
        ctx.lineWidth = 1;
        ctx.stroke();

        // Pièces (idle : 5 pièces sur le plateau)
        if (this.state === 'idle') {
            ctx.fillStyle = '#d4a040';
            ctx.font = 'bold 15px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('COIN PUSHER', w / 2, 34);
            for (let i = 0; i < 5; i++) {
                ctx.beginPath();
                ctx.arc(50 + i * 55, 100, 14, 0, Math.PI * 2);
                ctx.fill();
                ctx.strokeStyle = '#a07c20';
                ctx.lineWidth = 2;
                ctx.stroke();
            }
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('10 pièces · ~30 % de chance par pièce', w / 2, h - 20);
            return;
        }

        // Fin : pièces gagnées empilées
        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 16px sans-serif';
        ctx.fillText('COIN PUSHER', w / 2, 30);
        const won = this.state.coins_won;
        const maxShow = Math.min(won, 12);
        for (let i = 0; i < maxShow; i++) {
            const x = w / 2 - 60 + (i % 6) * 24;
            const y = 70 + Math.floor(i / 6) * 24;
            ctx.beginPath();
            ctx.arc(x, y, 10, 0, Math.PI * 2);
            ctx.fill();
            ctx.strokeStyle = '#a07c20';
            ctx.lineWidth = 1.5;
            ctx.stroke();
        }
        ctx.fillStyle = '#f0f0f0';
        ctx.font = 'bold 15px sans-serif';
        ctx.fillText(won + ' pièces tombées · ' + fmtMult(this.state.multiplier), w / 2, h - 20);
    }

    play(data, callback) {
        this.state = data;
        this.draw();
        setTimeout(() => callback(), 800);
    }
}

// =========================================================================
// 12. Jackpot
// =========================================================================

class JackpotAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.pot = 0;
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        // Pot
        ctx.fillStyle = '#8a6a20';
        ctx.beginPath();
        ctx.moveTo(w / 2 - 70, h / 2 + 30);
        ctx.quadraticCurveTo(w / 2 - 80, h / 2 - 60, w / 2, h / 2 - 60);
        ctx.quadraticCurveTo(w / 2 + 80, h / 2 - 60, w / 2 + 70, h / 2 + 30);
        ctx.closePath();
        ctx.fill();
        ctx.strokeStyle = '#d4a040';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Or
        ctx.fillStyle = '#e8c040';
        ctx.beginPath();
        ctx.ellipse(w / 2, h / 2 - 60, 72, 12, 0, 0, Math.PI * 2);
        ctx.fill();

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 14px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('JACKPOT', w / 2, 26);

        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 20px sans-serif';
        const pot = this.state !== 'idle' ? this.state.pot_before : this.pot;
        ctx.fillText(Math.round(pot).toLocaleString('fr-FR') + ' pts', w / 2, h / 2 + 6);

        if (this.state === 'idle') {
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('2 % de chance · 80 % des mises alimentent le pot', w / 2, h - 20);
        } else if (this.state.won) {
            ctx.fillStyle = '#50b050';
            ctx.font = 'bold 18px sans-serif';
            ctx.fillText('VOUS REMPORTEZ LE POT !', w / 2, h - 24);
        } else {
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('Pas de chance · nouveau pot : ' + Math.round(this.state.pot_after).toLocaleString('fr-FR') + ' pts', w / 2, h - 20);
        }
    }

    play(data, callback) {
        this.state = data;
        this.draw();
        setTimeout(() => callback(), 800);
    }
}

// =========================================================================
// 13. Battle
// =========================================================================

class BattleAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 20px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('BATTLE', w / 2, 26);

        if (this.state === 'idle') {
            ctx.font = '42px sans-serif';
            ctx.fillText('😈', w * 0.3, h / 2 + 10);
            ctx.fillText('🤖', w * 0.7, h / 2 + 10);
            ctx.fillStyle = '#8a8a9a';
            ctx.font = 'bold 16px sans-serif';
            ctx.fillText('VS', w / 2, h / 2 + 10);
            ctx.font = '12px sans-serif';
            ctx.fillText('Chacun lance un dé · le plus grand gagne', w / 2, h - 20);
            return;
        }

        ctx.font = '42px sans-serif';
        ctx.fillText('😈', w * 0.3, h / 2 + 10);
        ctx.fillText('🤖', w * 0.7, h / 2 + 10);

        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 18px sans-serif';
        ctx.fillText(String(this.state.player_roll), w * 0.3, h / 2 + 56);
        ctx.fillText(String(this.state.bot_roll), w * 0.7, h / 2 + 56);

        ctx.fillStyle = this.state.win ? '#50b050' : '#c0202a';
        ctx.font = 'bold 16px sans-serif';
        ctx.fillText(this.state.win ? 'VICTOIRE !' : 'DÉFAITE', w / 2, h - 24);
    }

    play(data, callback) {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        let frame = 0;
        const anim = setInterval(() => {
            ctx.clearRect(0, 0, w, h);
            ctx.fillStyle = '#1c1c2a';
            ctx.fillRect(0, 0, w, h);
            ctx.fillStyle = '#d4a040';
            ctx.font = 'bold 20px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('BATTLE', w / 2, 26);
            ctx.font = '42px sans-serif';
            ctx.fillText('😈', w * 0.3, h / 2 + 10);
            ctx.fillText('🤖', w * 0.7, h / 2 + 10);
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 18px sans-serif';
            ctx.fillText(String(1 + (frame * 3) % 6), w * 0.3, h / 2 + 56);
            ctx.fillText(String(1 + (frame * 2) % 6), w * 0.7, h / 2 + 56);
            frame++;
            if (frame > 10) {
                clearInterval(anim);
                this.state = data;
                this.draw();
                callback();
            }
        }, 70);
    }
}

// =========================================================================
// 14. Tournament
// =========================================================================

class TournamentAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.state = 'idle';
        this.draw();
    }

    draw() {
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#1c1c2a';
        ctx.fillRect(0, 0, w, h);

        ctx.fillStyle = '#d4a040';
        ctx.font = 'bold 15px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('TOURNAMENT', w / 2, 20);

        const icons = ['🪙', '🎲', '📈', '🫧', '🎡'];
        const slotW = 56;
        const gap = 10;
        const total = 5 * slotW + 4 * gap;
        const startX = (w - total) / 2;
        const y = 34;
        const slotH = 66;

        for (let i = 0; i < 5; i++) {
            const x = startX + i * (slotW + gap);
            ctx.fillStyle = '#2a2a42';
            roundRect(ctx, x, y, slotW, slotH, 8);
            ctx.fill();
            ctx.strokeStyle = '#44445c';
            ctx.stroke();

            if (this.state !== 'idle' && this.state.results && i < this.state.results.length) {
                const r = this.state.results[i];
                ctx.fillStyle = r.win ? '#50b050' : '#c0202a';
                roundRect(ctx, x, y, slotW, 14, 4);
                ctx.fill();
                ctx.fillStyle = r.win ? '#1c1c2a' : '#ffffff';
                ctx.font = 'bold 12px sans-serif';
                ctx.fillText(r.win ? '✓' : '✗', x + slotW / 2, y + 8);
            }

            ctx.font = '26px sans-serif';
            ctx.fillText(icons[i], x + slotW / 2, y + slotH / 2 + 12);
        }

        if (this.state === 'idle') {
            ctx.fillStyle = '#8a8a9a';
            ctx.font = '12px sans-serif';
            ctx.fillText('5 épreuves · 50 % chacune · gain = score × 0,8', w / 2, h - 16);
        } else {
            ctx.fillStyle = '#f0f0f0';
            ctx.font = 'bold 15px sans-serif';
            ctx.fillText('Score ' + this.state.score + '/5 · ' + fmtMult(this.state.multiplier), w / 2, h - 16);
        }
    }

    play(data, callback) {
        // Animation séquentielle : chaque épreuve se révèle l'une après l'autre
        const { ctx } = this;
        const w = this.canvas.width;
        const h = this.canvas.height;
        const icons = ['🪙', '🎲', '📈', '🫧', '🎡'];
        const slotW = 56;
        const gap = 10;
        const total = 5 * slotW + 4 * gap;
        const startX = (w - total) / 2;
        const y = 34;
        const slotH = 66;
        let revealed = 0;

        const timer = setInterval(() => {
            if (revealed >= 5) {
                clearInterval(timer);
                this.state = data;
                this.draw();
                callback();
                return;
            }
            const i = revealed;
            const x = startX + i * (slotW + gap);
            const r = data.results[i];
            ctx.fillStyle = r.win ? '#50b050' : '#c0202a';
            roundRect(ctx, x, y, slotW, 14, 4);
            ctx.fill();
            ctx.fillStyle = r.win ? '#1c1c2a' : '#ffffff';
            ctx.font = 'bold 12px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(r.win ? '✓' : '✗', x + slotW / 2, y + 8);
            revealed++;
        }, 400);
    }
}

// =========================================================================
// Registre des animations supplémentaires
// =========================================================================

const extraAnimations = {};

function getExtraAnimation(game) {
    if (extraAnimations[game]) return extraAnimations[game];
    const canvas = document.querySelector(`[data-canvas="${game}"]`);
    if (!canvas) return null;
    switch (game) {
        case 'video_poker': extraAnimations[game] = new VideoPokerAnimation(canvas); break;
        case 'baccarat': extraAnimations[game] = new BaccaratAnimation(canvas); break;
        case 'sic_bo': extraAnimations[game] = new SicBoAnimation(canvas); break;
        case 'dragon_tiger': extraAnimations[game] = new DragonTigerAnimation(canvas); break;
        case 'limbo': extraAnimations[game] = new LimboAnimation(canvas); break;
        case 'tower': extraAnimations[game] = new TowerAnimation(canvas); break;
        case 'dice_ou': extraAnimations[game] = new DiceOuAnimation(canvas); break;
        case 'rps': extraAnimations[game] = new RpsAnimation(canvas); break;
        case 'memory': extraAnimations[game] = new MemoryAnimation(canvas); break;
        case 'bingo': extraAnimations[game] = new BingoAnimation(canvas); break;
        case 'coin_pusher': extraAnimations[game] = new CoinPusherAnimation(canvas); break;
        case 'jackpot': extraAnimations[game] = new JackpotAnimation(canvas); break;
        case 'battle': extraAnimations[game] = new BattleAnimation(canvas); break;
        case 'tournament': extraAnimations[game] = new TournamentAnimation(canvas); break;
    }
    return extraAnimations[game];
}

window.GamesExtra = { getAnimation: getExtraAnimation };

// =========================================================================
// Handlers de formulaire pour les 14 nouveaux jeux
// =========================================================================

// --- Video Poker (interactif) ---
const videoPokerForm = document.querySelector('[data-game-form="video_poker"]');
const videoPokerInput = document.querySelector('[data-vp-input]');
if (videoPokerForm && videoPokerInput) {
    const anim = getExtraAnimation('video_poker');
    // Clic sur le canvas : basculer la garde
    const canvas = document.querySelector('[data-canvas="video_poker"]');
    if (canvas && anim) {
        canvas.addEventListener('click', () => {
            if (anim.phase !== 'play') return;
            const keep = anim.keep.map((k) => (k ? '1' : '0')).join('');
            videoPokerInput.value = 'keep:' + keep;
        });
    }
    videoPokerForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        // Construire la garde à partir de l'animation
        const keep = anim && anim.phase === 'play' ? anim.keep.map((k) => (k ? '1' : '0')).join('') : '11111';
        const choice = 'keep:' + keep;
        videoPokerInput.value = choice;
        clearResult('video_poker');
        disableForm(videoPokerForm, true);

        const result = await playGame(videoPokerForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('video_poker', result.cost);
            if (anim && result.ok && result.data?.hand) {
                anim.play(result.data, () => {
                    showResultWithCost('video_poker', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(videoPokerForm, false);
                });
            } else {
                showResultWithCost('video_poker', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(videoPokerForm, false);
            }
        } else {
            disableForm(videoPokerForm, false);
        }
    });
}

// --- Baccarat ---
const baccaratForm = document.querySelector('[data-game-form="baccarat"]');
if (baccaratForm) {
    baccaratForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? 'joueur';
        const anim = getExtraAnimation('baccarat');
        clearResult('baccarat');
        disableForm(baccaratForm, true);

        const result = await playGame(baccaratForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('baccarat', result.cost);
            if (anim && result.ok && result.data?.winner) {
                anim.play(result.data, () => {
                    showResultWithCost('baccarat', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(baccaratForm, false);
                });
            } else {
                showResultWithCost('baccarat', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(baccaratForm, false);
            }
        } else {
            disableForm(baccaratForm, false);
        }
    });
}

// --- Sic Bo ---
const sicBoForm = document.querySelector('[data-game-form="sic_bo"]');
if (sicBoForm) {
    sicBoForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? 'small';
        const anim = getExtraAnimation('sic_bo');
        clearResult('sic_bo');
        disableForm(sicBoForm, true);

        const result = await playGame(sicBoForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('sic_bo', result.cost);
            if (anim && result.ok && result.data?.dice) {
                anim.play(result.data, () => {
                    showResultWithCost('sic_bo', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(sicBoForm, false);
                });
            } else {
                showResultWithCost('sic_bo', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(sicBoForm, false);
            }
        } else {
            disableForm(sicBoForm, false);
        }
    });
}

// --- Dragon Tiger ---
const dragonTigerForm = document.querySelector('[data-game-form="dragon_tiger"]');
if (dragonTigerForm) {
    dragonTigerForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? 'dragon';
        const anim = getExtraAnimation('dragon_tiger');
        clearResult('dragon_tiger');
        disableForm(dragonTigerForm, true);

        const result = await playGame(dragonTigerForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('dragon_tiger', result.cost);
            if (anim && result.ok && result.data?.winner) {
                anim.play(result.data, () => {
                    showResultWithCost('dragon_tiger', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(dragonTigerForm, false);
                });
            } else {
                showResultWithCost('dragon_tiger', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(dragonTigerForm, false);
            }
        } else {
            disableForm(dragonTigerForm, false);
        }
    });
}

// --- Limbo ---
const limboForm = document.querySelector('[data-game-form="limbo"]');
if (limboForm) {
    const limboSlider = limboForm.querySelector('[data-choice-input="limbo"]');
    const limboDisplay = limboForm.querySelector('[data-choice-display="limbo"]');
    if (limboSlider && limboDisplay) {
        limboSlider.addEventListener('input', () => {
            limboDisplay.textContent = '×' + limboSlider.value.replace('.', ',');
        });
    }
    limboForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = limboForm.querySelector('[name="choice"]')?.value ?? '2';
        const anim = getExtraAnimation('limbo');
        clearResult('limbo');
        disableForm(limboForm, true);

        const result = await playGame(limboForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('limbo', result.cost);
            if (anim && result.ok && result.data?.roll !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('limbo', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(limboForm, false);
                });
            } else {
                showResultWithCost('limbo', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(limboForm, false);
            }
        } else {
            disableForm(limboForm, false);
        }
    });
}

// --- Tower (interactif) ---
const towerForm = document.querySelector('[data-game-form="tower"]');
const towerPlayPanel = document.querySelector('[data-tower-phase="play"]');
const towerStartPanel = document.querySelector('[data-tower-phase="start"]');
const towerCashoutBtn = document.querySelector('[data-tower-cashout]');
const towerRestartBtn = document.querySelector('[data-tower-restart]');
const towerMultDisplay = document.querySelector('[data-tower-multiplier]');
const towerFloorDisplay = document.querySelector('[data-tower-floor]');

let towerGameState = null; // { gameId, level, tiles, traps, floors, cost }

if (towerForm) {
    towerForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.towerLevel ?? '1';
        const anim = getExtraAnimation('tower');
        clearResult('tower');
        disableForm(towerForm, true);

        const result = await playGame(towerForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('tower', result.cost);
            if (result.ok && result.data?.game_id) {
                towerGameState = {
                    gameId: result.data.game_id,
                    level: result.data.level,
                    tiles: result.data.tiles,
                    traps: result.data.traps,
                    floors: result.data.floors,
                    cost: result.cost,
                };
                if (anim) {
                    anim.start(result.data);
                    anim.onTileClick = (tile) => revealTowerTile(tile);
                }
                if (towerStartPanel) towerStartPanel.hidden = true;
                if (towerPlayPanel) towerPlayPanel.hidden = false;
                if (towerMultDisplay) towerMultDisplay.textContent = '×1,00';
                if (towerFloorDisplay) towerFloorDisplay.textContent = 'Étage 0/' + result.data.floors;
                showResult('tower', 'Niveau ' + result.data.level + ' : montez la tour étage par étage. Cliquez une tuile.', false);
                if (result.balance !== undefined) updateBalance(result.balance);
            } else {
                showResultWithCost('tower', result);
                if (result.balance !== undefined) updateBalance(result.balance);
            }
            disableForm(towerForm, false);
        } else {
            disableForm(towerForm, false);
        }
    });
}

async function revealTowerTile(tile) {
    if (!towerGameState) return;
    const anim = getExtraAnimation('tower');
    const csrf = document.querySelector('[data-csrf]')?.dataset.csrf ?? '';

    try {
        const response = await fetch('/mini-jeux/tower/reveler', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'Accept': 'application/json',
            },
            body: new URLSearchParams({
                '_token': csrf,
                'game_id': String(towerGameState.gameId),
                'tile': String(tile),
            }),
        });

        if (!response.ok) return;
        const ct = response.headers.get('content-type') ?? '';
        if (!ct.includes('application/json')) return;
        const result = await response.json();

        if (!result.ok) {
            showResult('tower', result.message, false);
            return;
        }

        const data = result.data;
        if (data.is_trap) {
            // Game over
            if (anim) {
                anim.reveal(tile, true);
                if (data.floor_traps) anim.revealTileTraps(data.current_floor, data.floor_traps);
            }
            showResultWithCost('tower', result);
            if (result.balance !== undefined) updateBalance(result.balance);
            endTowerGame();
        } else if (data.status === 'cashed_out') {
            // Tous les étages franchis
            if (anim) {
                anim.reveal(tile, false);
                anim.revealAll(data.floor_traps);
            }
            showResultWithCost('tower', result);
            if (result.balance !== undefined) updateBalance(result.balance);
            endTowerGame();
        } else {
            // Étage franchi : continuer
            if (anim) {
                anim.reveal(tile, false);
                anim.advance(data.current_floor, data.multiplier);
            }
            if (towerMultDisplay) towerMultDisplay.textContent = '×' + String(data.multiplier).replace('.', ',');
            if (towerFloorDisplay) towerFloorDisplay.textContent = 'Étage ' + data.current_floor + '/' + towerGameState.floors;
            if (result.balance !== undefined) updateBalance(result.balance);
            window.SoundFX?.play('reveal');
        }
    } catch {
        // Erreur réseau : ignorer
    }
}

if (towerCashoutBtn) {
    towerCashoutBtn.addEventListener('click', async () => {
        if (!towerGameState) return;
        const csrf = document.querySelector('[data-csrf]')?.dataset.csrf ?? '';

        towerCashoutBtn.disabled = true;
        try {
            const response = await fetch('/mini-jeux/tower/encaisser', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/json',
                },
                body: new URLSearchParams({
                    '_token': csrf,
                    'game_id': String(towerGameState.gameId),
                }),
            });

            if (!response.ok) return;
            const ct = response.headers.get('content-type') ?? '';
            if (!ct.includes('application/json')) return;
            const result = await response.json();

            if (result.ok) {
                const anim = getExtraAnimation('tower');
                if (anim && result.data?.floor_traps) anim.revealAll(result.data.floor_traps);
                showResultWithCost('tower', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                endTowerGame();
            } else {
                showResult('tower', result.message, false);
            }
        } catch {
            // Erreur réseau
        }
        towerCashoutBtn.disabled = false;
    });
}

if (towerRestartBtn) {
    towerRestartBtn.addEventListener('click', () => {
        endTowerGame();
        clearResult('tower');
    });
}

function endTowerGame() {
    towerGameState = null;
    const anim = getExtraAnimation('tower');
    if (anim) anim.end();
    if (towerPlayPanel) towerPlayPanel.hidden = true;
    if (towerStartPanel) towerStartPanel.hidden = false;
    if (towerCashoutBtn) towerCashoutBtn.disabled = false;
}

// --- Dice Over/Under ---
const diceOuForm = document.querySelector('[data-game-form="dice_ou"]');
if (diceOuForm) {
    // Seuil personnalisé : mettre à jour les boutons avant soumission
    const thresholdInput = document.querySelector('#diceou-choice');
    if (thresholdInput) {
        thresholdInput.addEventListener('input', () => {
            const v = Math.max(2, Math.min(98, parseInt(thresholdInput.value || '50', 10)));
            const underBtn = diceOuForm.querySelector('[data-diceou-submit="under"]');
            const overBtn = diceOuForm.querySelector('[data-diceou-submit="over"]');
            if (underBtn) underBtn.value = 'under:' + v;
            if (overBtn) overBtn.value = 'over:' + v;
        });
    }

    diceOuForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.value ?? 'over:50';
        const anim = getExtraAnimation('dice_ou');
        clearResult('dice_ou');
        disableForm(diceOuForm, true);

        const result = await playGame(diceOuForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('dice_ou', result.cost);
            if (anim && result.ok && result.data?.roll !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('dice_ou', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(diceOuForm, false);
                });
            } else {
                showResultWithCost('dice_ou', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(diceOuForm, false);
            }
        } else {
            disableForm(diceOuForm, false);
        }
    });
}

// --- Pierre-Feuille-Ciseaux ---
const rpsForm = document.querySelector('[data-game-form="rps"]');
if (rpsForm) {
    rpsForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? 'pierre';
        const anim = getExtraAnimation('rps');
        clearResult('rps');
        disableForm(rpsForm, true);

        const result = await playGame(rpsForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('rps', result.cost);
            if (anim && result.ok && result.data?.result) {
                anim.play(result.data, () => {
                    showResultWithCost('rps', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(rpsForm, false);
                });
            } else {
                showResultWithCost('rps', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(rpsForm, false);
            }
        } else {
            disableForm(rpsForm, false);
        }
    });
}

// --- Memory ---
const memoryForm = document.querySelector('[data-game-form="memory"]');
if (memoryForm) {
    memoryForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getExtraAnimation('memory');
        clearResult('memory');
        disableForm(memoryForm, true);

        const result = await playGame(memoryForm);
        if (result) {
            if (result.ok && result.cost) showPending('memory', result.cost);
            if (anim && result.ok && result.data?.cards) {
                anim.play(result.data, () => {
                    showResultWithCost('memory', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(memoryForm, false);
                });
            } else {
                showResultWithCost('memory', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(memoryForm, false);
            }
        } else {
            disableForm(memoryForm, false);
        }
    });
}

// --- Bingo ---
const bingoForm = document.querySelector('[data-game-form="bingo"]');
if (bingoForm) {
    bingoForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getExtraAnimation('bingo');
        clearResult('bingo');
        disableForm(bingoForm, true);

        const result = await playGame(bingoForm);
        if (result) {
            if (result.ok && result.cost) showPending('bingo', result.cost);
            if (anim && result.ok && result.data?.card) {
                anim.play(result.data, () => {
                    showResultWithCost('bingo', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(bingoForm, false);
                });
            } else {
                showResultWithCost('bingo', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(bingoForm, false);
            }
        } else {
            disableForm(bingoForm, false);
        }
    });
}

// --- Coin Pusher ---
const coinPusherForm = document.querySelector('[data-game-form="coin_pusher"]');
if (coinPusherForm) {
    coinPusherForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getExtraAnimation('coin_pusher');
        clearResult('coin_pusher');
        disableForm(coinPusherForm, true);

        const result = await playGame(coinPusherForm);
        if (result) {
            if (result.ok && result.cost) showPending('coin_pusher', result.cost);
            if (anim && result.ok && result.data?.coins_won !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('coin_pusher', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(coinPusherForm, false);
                });
            } else {
                showResultWithCost('coin_pusher', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(coinPusherForm, false);
            }
        } else {
            disableForm(coinPusherForm, false);
        }
    });
}

// --- Jackpot ---
const jackpotForm = document.querySelector('[data-game-form="jackpot"]');
if (jackpotForm) {
    jackpotForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getExtraAnimation('jackpot');
        clearResult('jackpot');
        disableForm(jackpotForm, true);

        const result = await playGame(jackpotForm);
        if (result) {
            if (result.ok && result.cost) showPending('jackpot', result.cost);
            if (anim && result.ok && result.data?.pot_after !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('jackpot', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(jackpotForm, false);
                });
            } else {
                showResultWithCost('jackpot', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(jackpotForm, false);
            }
        } else {
            disableForm(jackpotForm, false);
        }
    });
}

// --- Battle ---
const battleForm = document.querySelector('[data-game-form="battle"]');
if (battleForm) {
    battleForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getExtraAnimation('battle');
        clearResult('battle');
        disableForm(battleForm, true);

        const result = await playGame(battleForm);
        if (result) {
            if (result.ok && result.cost) showPending('battle', result.cost);
            if (anim && result.ok && result.data?.player_roll !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('battle', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(battleForm, false);
                });
            } else {
                showResultWithCost('battle', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(battleForm, false);
            }
        } else {
            disableForm(battleForm, false);
        }
    });
}

// --- Tournament ---
const tournamentForm = document.querySelector('[data-game-form="tournament"]');
if (tournamentForm) {
    tournamentForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getExtraAnimation('tournament');
        clearResult('tournament');
        disableForm(tournamentForm, true);

        const result = await playGame(tournamentForm);
        if (result) {
            if (result.ok && result.cost) showPending('tournament', result.cost);
            if (anim && result.ok && result.data?.results) {
                anim.play(result.data, () => {
                    showResultWithCost('tournament', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(tournamentForm, false);
                });
            } else {
                showResultWithCost('tournament', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(tournamentForm, false);
            }
        } else {
            disableForm(tournamentForm, false);
        }
    });
}
