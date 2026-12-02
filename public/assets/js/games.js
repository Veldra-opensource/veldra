/**
 * Mini-jeux : animations Canvas et interactions.
 *
 * Le résultat vient toujours du serveur. Le JS ne fait qu'animer les
 * contrôles pendant l'aller-retour HTTP, puis afficher le résultat.
 *
 * Architecture :
 * - Onglets : bascule entre lobby et jeux.
 * - Chaque jeu a une classe d'animation Canvas dédiée.
 * - Les formulaires sont soumis en AJAX (fetch) pour ne pas recharger la page.
 */

// =========================================================================
// Onglets : bascule entre lobby et jeux
// =========================================================================

const tabs = document.querySelectorAll('[data-tab]');
const panels = document.querySelectorAll('[data-panel]');
const cardTriggers = document.querySelectorAll('[data-tab-trigger]');
const catGroups = document.querySelectorAll('[data-cat-group]');

function closeCatMenus() {
    for (const group of catGroups) {
        const toggle = group.querySelector('[data-cat-toggle]');
        const menu = group.querySelector('[data-cat-menu]');
        toggle.setAttribute('aria-expanded', 'false');
        menu.hidden = true;
    }
}

function switchTo(target) {
    closeCatMenus();
    for (const t of tabs) {
        const active = t.dataset.tab === target;
        t.setAttribute('aria-selected', active ? 'true' : 'false');
    }
    for (const panel of panels) {
        const show = panel.dataset.panel === target;
        panel.classList.toggle('games__panel--active', show);
        panel.hidden = !show;
    }
    // Initialiser l'animation du panel visible pour ne pas avoir un canvas noir
    if (target !== 'lobby') {
        getAnimation(target);
    }
}

for (const tab of tabs) {
    tab.addEventListener('click', () => switchTo(tab.dataset.tab));
}
for (const trigger of cardTriggers) {
    trigger.addEventListener('click', () => switchTo(trigger.dataset.tabTrigger));
}

// Sous-menus de catégories : un seul ouvert à la fois, fermeture au clic
// extérieur et à Échap. Le clic sur un jeu du sous-menu bascule le panneau
// (listener data-tab) puis referme le menu (remontée au document).
for (const group of catGroups) {
    const toggle = group.querySelector('[data-cat-toggle]');
    const menu = group.querySelector('[data-cat-menu]');

    toggle.addEventListener('click', (event) => {
        event.stopPropagation();
        const isOpen = toggle.getAttribute('aria-expanded') === 'true';
        closeCatMenus();
        if (!isOpen) {
            toggle.setAttribute('aria-expanded', 'true');
            menu.hidden = false;
        }
    });
}

document.addEventListener('click', closeCatMenus);
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        closeCatMenus();
    }
});

// =========================================================================
// Solde et résultats
// =========================================================================

function updateBalance(newBalance) {
    const el = document.querySelector('[data-balance]');
    if (!el) return;
    el.textContent = Math.round(newBalance).toLocaleString('fr-FR');
    el.dataset.balance = String(newBalance);
}

function showResult(game, message, isWin) {
    const el = document.querySelector(`[data-result="${game}"]`);
    if (!el) return;
    el.textContent = message;
    el.classList.remove('games__result--win', 'games__result--lose');
    if (isWin) el.classList.add('games__result--win');
    else if (message) el.classList.add('games__result--lose');
}

function showPending(game, cost) {
    const el = document.querySelector(`[data-result="${game}"]`);
    if (!el) return;
    el.textContent = `Mise : ${cost} pts en cours…`;
    el.classList.remove('games__result--win', 'games__result--lose');
    window.SoundFX?.play('click');
}

function showResultWithCost(game, result) {
    const el = document.querySelector(`[data-result="${game}"]`);
    if (!el || !result) return;
    const isWin = result.result === 'win';
    const reward = result.reward ?? 0;
    const cost = result.cost ?? 0;
    const net = reward - cost;
    let text = result.message;
    if (result.ok) {
        if (net >= 0) {
            text += ` (+${net} pts)`;
        } else {
            text += ` (${net} pts)`;
        }
    }
    el.textContent = text;
    el.classList.remove('games__result--win', 'games__result--lose');
    if (isWin) el.classList.add('games__result--win');
    else el.classList.add('games__result--lose');

    // Retour sonore : pièces à l'encaissement, jingle en cas de gain,
    // tonalité basse en cas de perte.
    if (result.data?.status === 'cashed_out') {
        window.SoundFX?.play('coins');
    } else if (isWin) {
        window.SoundFX?.play('win');
    } else if (result.result === 'lose') {
        window.SoundFX?.play('lose');
    }
}

function clearResult(game) {
    const el = document.querySelector(`[data-result="${game}"]`);
    if (!el) return;
    el.textContent = '';
    el.classList.remove('games__result--win', 'games__result--lose');
}

function disableForm(form, disabled) {
    for (const btn of form.querySelectorAll('button')) {
        btn.disabled = disabled;
    }
}

// =========================================================================
// AJAX : soumission d'une partie
// =========================================================================

async function playGame(form, choice) {
    const csrf = document.querySelector('[data-csrf]')?.dataset.csrf ?? '';
    const formData = new FormData(form);
    formData.set('_token', csrf);
    if (choice) formData.set('choice', choice);

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: formData,
            headers: { 'Accept': 'application/json' },
        });
        if (!response.ok) return null;
        const ct = response.headers.get('content-type') ?? '';
        if (!ct.includes('application/json')) return null;
        return await response.json();
    } catch {
        return null;
    }
}

// =========================================================================
// Pile ou Face — pièce qui saute, tourne en 3D et retombe
// =========================================================================

class CoinFlipAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.cx = canvas.width / 2;
        this.cy = canvas.height / 2 + 40;
        this.radius = 55;
        this.trail = [];
        this.particles = [];
        this.reset();
    }

    reset() {
        this.yOffset = 0;
        this.vy = 0;
        this.angle = 0;
        this.spinSpeed = 0;
        this.xDrift = 0;
        this.bounces = 0;
        this.running = false;
        this.targetSide = 'pile';
        this.onComplete = null;
        this.trail = [];
        this.particles = [];
        this.draw();
    }

    play(result, onComplete) {
        this.targetSide = result;
        this.onComplete = onComplete ?? null;
        this.yOffset = 0;
        this.vy = -17 - Math.random() * 4;
        this.spinSpeed = 0.36 + Math.random() * 0.16;
        this.xDrift = (Math.random() - 0.5) * 30;
        this.bounces = 0;
        this.running = true;
        this.trail = [];
        this.particles = [];
        this.animate();
    }

    animate() {
        // Physique
        this.yOffset += this.vy;
        this.vy += 0.7; // gravité
        this.angle += this.spinSpeed;

        // Traînée de mouvement pendant le vol
        this.trail.push({ x: this.xDrift * Math.min(1, -this.yOffset / 100), y: this.yOffset, scale: Math.abs(Math.cos(this.angle)) });
        if (this.trail.length > 6) this.trail.shift();

        // Sol
        if (this.yOffset > 0) {
            this.yOffset = 0;
            if (Math.abs(this.vy) > 3 && this.bounces < 2) {
                this.vy = -this.vy * 0.35;
                this.spinSpeed *= 0.4;
                this.bounces++;
            } else {
                this.vy = 0;
                this.spinSpeed *= 0.85;
                if (Math.abs(this.spinSpeed) < 0.02) {
                    // Aligner sur la face finale
                    const target = this.targetSide === 'pile' ? 0 : Math.PI;
                    this.angle = target;
                    this.running = false;
                    this.trail = [];
                    this.spawnBurst(this.targetSide === 'pile' ? '#f0d060' : '#70d070');
                    this.settle();
                    return;
                }
            }
        }

        this.draw();
        if (this.running || this.yOffset < 0) {
            requestAnimationFrame(() => this.animate());
        }
    }

    spawnBurst(color) {
        const count = 16;
        for (let i = 0; i < count; i++) {
            const a = (Math.PI * 2 * i) / count + Math.random() * 0.25;
            const speed = 2.2 + Math.random() * 3;
            this.particles.push({
                x: this.cx + this.xDrift, y: this.cy,
                vx: Math.cos(a) * speed, vy: Math.sin(a) * speed - 2,
                life: 1, size: 2 + Math.random() * 2.5, color,
            });
        }
    }

    settle() {
        const step = () => {
            for (const p of this.particles) {
                p.x += p.vx; p.y += p.vy; p.vy += 0.15; p.life -= 0.028;
            }
            this.particles = this.particles.filter((p) => p.life > 0);
            this.draw();
            if (this.particles.length) {
                requestAnimationFrame(step);
            } else if (this.onComplete) {
                this.onComplete();
            }
        };
        step();
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        const y = this.cy + this.yOffset;
        const x = this.cx + this.xDrift * Math.min(1, -this.yOffset / 100);
        const scaleX = Math.cos(this.angle);
        const isPile = scaleX > 0;
        const glowColor = isPile ? '212, 165, 60' : '80, 176, 80';

        // Halo ambiant derrière la pièce — respire même au repos
        const haloR = this.radius * 2.1;
        const halo = ctx.createRadialGradient(x, this.cy, this.radius * 0.4, x, this.cy, haloR);
        halo.addColorStop(0, `rgba(${glowColor}, 0.22)`);
        halo.addColorStop(1, `rgba(${glowColor}, 0)`);
        ctx.fillStyle = halo;
        ctx.beginPath();
        ctx.arc(x, this.cy, haloR, 0, Math.PI * 2);
        ctx.fill();

        // Traînée de mouvement (silhouettes fantômes qui s'estompent)
        for (let i = 0; i < this.trail.length; i++) {
            const t = this.trail[i];
            const alpha = ((i + 1) / this.trail.length) * 0.12;
            ctx.save();
            ctx.globalAlpha = alpha;
            ctx.translate(this.cx + t.x, this.cy + t.y);
            ctx.scale(Math.max(0.02, t.scale), 1);
            ctx.fillStyle = isPile ? '#e8c040' : '#50b050';
            ctx.beginPath();
            ctx.arc(0, 0, this.radius, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }

        // Ombre au sol (plus petite quand la pièce est haute)
        const shadowAlpha = Math.max(0.05, 0.3 + this.yOffset / 200);
        const shadowScale = Math.max(0.4, 1 + this.yOffset / 150);
        ctx.save();
        ctx.translate(x, this.cy + this.radius + 15);
        ctx.scale(shadowScale, shadowScale * 0.25);
        ctx.fillStyle = `rgba(0,0,0,${shadowAlpha})`;
        ctx.beginPath();
        ctx.arc(0, 0, this.radius, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();

        // Pièce
        ctx.save();
        ctx.translate(x, y);
        const absScale = Math.abs(scaleX);
        ctx.scale(Math.max(0.02, absScale), 1);

        // Tranche (épaisseur visible quand la pièce est de profil)
        const edgeThickness = 10 * Math.abs(Math.sin(this.angle));
        if (edgeThickness > 0.5) {
            ctx.save();
            ctx.scale(1, edgeThickness / 10 + 0.5);
            const edgeGrad = ctx.createLinearGradient(-this.radius, 0, this.radius, 0);
            edgeGrad.addColorStop(0, '#8a6a20');
            edgeGrad.addColorStop(0.5, '#d4b040');
            edgeGrad.addColorStop(1, '#8a6a20');
            ctx.fillStyle = edgeGrad;
            ctx.beginPath();
            ctx.arc(0, 0, this.radius, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }

        // Face
        const grad = ctx.createRadialGradient(-18, -18, 4, 0, 0, this.radius);
        if (isPile) {
            grad.addColorStop(0, '#fff2c0');
            grad.addColorStop(0.45, '#f0d060');
            grad.addColorStop(0.8, '#d4a030');
            grad.addColorStop(1, '#8a6a20');
        } else {
            grad.addColorStop(0, '#c8f0c0');
            grad.addColorStop(0.45, '#60c060');
            grad.addColorStop(0.8, '#308030');
            grad.addColorStop(1, '#1a4a1a');
        }
        ctx.fillStyle = grad;
        ctx.beginPath();
        ctx.arc(0, 0, this.radius, 0, Math.PI * 2);
        ctx.fill();

        // Bordure
        ctx.strokeStyle = isPile ? '#8a6a20' : '#206020';
        ctx.lineWidth = 3;
        ctx.stroke();

        // Cercle intérieur
        ctx.strokeStyle = isPile ? '#c9a040' : '#40a040';
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.arc(0, 0, this.radius - 8, 0, Math.PI * 2);
        ctx.stroke();

        // Reflet spéculaire (donne le rendu métallique poli)
        ctx.save();
        ctx.globalAlpha = 0.35;
        const sheen = ctx.createLinearGradient(-this.radius, -this.radius, 0, 0);
        sheen.addColorStop(0, 'rgba(255,255,255,0.9)');
        sheen.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = sheen;
        ctx.beginPath();
        ctx.arc(-this.radius * 0.3, -this.radius * 0.3, this.radius * 0.55, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();

        // Lettre
        if (absScale > 0.15) {
            ctx.fillStyle = isPile ? '#8a6a20' : '#206020';
            ctx.font = 'bold 42px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(isPile ? 'P' : 'F', 0, 2);
        }

        ctx.restore();

        // Particules de confettis à l'atterrissage
        for (const p of this.particles) {
            ctx.fillStyle = p.color;
            ctx.globalAlpha = Math.max(0, p.life);
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.globalAlpha = 1;
    }
}

// =========================================================================
// Dés — deux dés 3D qui roulent et rebondissent
// =========================================================================

class DiceAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.size = 50;
        this.dust = [];
        this.reset();
    }

    reset() {
        this.dice = [
            { x: 110, y: 130, vx: 0, vy: 0, rot: 0, rotSpeed: 0, value: 1, settled: true, trail: [] },
            { x: 290, y: 130, vx: 0, vy: 0, rot: 0, rotSpeed: 0, value: 1, settled: true, trail: [] },
        ];
        this.running = false;
        this.onComplete = null;
        this.dust = [];
        this.draw();
    }

    play(die1, die2, onComplete) {
        this.onComplete = onComplete ?? null;
        this.dice[0].value = die1;
        this.dice[1].value = die2;
        this.dice[0].x = 80 + Math.random() * 40;
        this.dice[0].y = 100;
        this.dice[0].vx = 3 + Math.random() * 3;
        this.dice[0].vy = -8 - Math.random() * 4;
        this.dice[0].rot = 0;
        this.dice[0].rotSpeed = 0.2 + Math.random() * 0.15;
        this.dice[0].settled = false;
        this.dice[0].trail = [];

        this.dice[1].x = 280 + Math.random() * 40;
        this.dice[1].y = 100;
        this.dice[1].vx = -3 - Math.random() * 3;
        this.dice[1].vy = -8 - Math.random() * 4;
        this.dice[1].rot = 0;
        this.dice[1].rotSpeed = -0.2 - Math.random() * 0.15;
        this.dice[1].settled = false;
        this.dice[1].trail = [];

        this.dust = [];
        this.running = true;
        this.frameCount = 0;
        this.animate();
    }

    animate() {
        this.frameCount++;
        const w = this.canvas.width;
        const h = this.canvas.height;
        const floor = h - 40;
        const gravity = 0.6;
        const friction = 0.985;

        for (const die of this.dice) {
            if (die.settled) continue;

            // Traînée de rotation : garde les dernières positions pour un flou de mouvement
            die.trail.push({ x: die.x, y: die.y, rot: die.rot });
            if (die.trail.length > 4) die.trail.shift();

            die.x += die.vx;
            die.y += die.vy;
            die.vy += gravity;
            die.rot += die.rotSpeed;
            die.vx *= friction;
            die.rotSpeed *= 0.99;

            // Sol
            if (die.y > floor) {
                die.y = floor;
                if (Math.abs(die.vy) > 2) {
                    this.spawnDust(die.x, floor + this.size / 2 - 4, Math.min(1, Math.abs(die.vy) / 10));
                    die.vy = -die.vy * 0.4;
                    die.rotSpeed *= 0.6;
                } else {
                    die.vy = 0;
                    die.vx *= 0.8;
                    if (Math.abs(die.vx) < 0.3 && Math.abs(die.rotSpeed) < 0.03) {
                        die.settled = true;
                        die.rot = 0;
                        die.trail = [];
                        this.spawnDust(die.x, floor + this.size / 2 - 4, 0.6);
                    }
                }
            }

            // Murs
            const margin = this.size / 2 + 5;
            if (die.x < margin) { die.x = margin; die.vx = -die.vx * 0.5; }
            if (die.x > w - margin) { die.x = w - margin; die.vx = -die.vx * 0.5; }
        }

        // Collision entre dés
        const d0 = this.dice[0], d1 = this.dice[1];
        const dx = d1.x - d0.x;
        const dy = d1.y - d0.y;
        const dist = Math.sqrt(dx * dx + dy * dy);
        const minDist = this.size;
        if (dist < minDist && dist > 0) {
            const overlap = minDist - dist;
            const nx = dx / dist;
            const ny = dy / dist;
            d0.x -= nx * overlap / 2;
            d0.y -= ny * overlap / 2;
            d1.x += nx * overlap / 2;
            d1.y += ny * overlap / 2;
            // Échange de vitesse simplifié
            const tmpVx = d0.vx;
            d0.vx = d1.vx * 0.7;
            d1.vx = tmpVx * 0.7;
        }

        this.updateDust();
        this.draw();

        if (this.dice.some(d => !d.settled)) {
            requestAnimationFrame(() => this.animate());
        } else {
            this.running = false;
            this.draw();
            if (this.onComplete) this.onComplete();
            this.continueDust();
        }
    }

    spawnDust(x, y, intensity) {
        const count = Math.round(4 + intensity * 5);
        for (let i = 0; i < count; i++) {
            const a = Math.PI + Math.random() * Math.PI;
            const speed = 0.6 + Math.random() * 1.8 * intensity;
            this.dust.push({
                x, y,
                vx: Math.cos(a) * speed, vy: Math.sin(a) * speed - 0.5,
                life: 1, size: 1.5 + Math.random() * 2,
            });
        }
    }

    updateDust() {
        for (const p of this.dust) {
            p.x += p.vx; p.y += p.vy; p.vy += 0.05; p.life -= 0.045;
        }
        this.dust = this.dust.filter((p) => p.life > 0);
    }

    continueDust() {
        if (!this.dust.length) return;
        const step = () => {
            this.updateDust();
            this.draw();
            if (this.dust.length) requestAnimationFrame(step);
        };
        step();
    }

    draw() {
        const ctx = this.ctx;
        ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);

        // Ombres
        for (const die of this.dice) {
            ctx.save();
            ctx.translate(die.x, this.canvas.height - 35);
            ctx.scale(1, 0.2);
            ctx.fillStyle = 'rgba(0,0,0,0.25)';
            ctx.beginPath();
            ctx.arc(0, 0, this.size / 2, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }

        // Traînées de mouvement (flou directionnel léger)
        for (const die of this.dice) {
            for (let i = 0; i < die.trail.length; i++) {
                const t = die.trail[i];
                ctx.save();
                ctx.globalAlpha = ((i + 1) / die.trail.length) * 0.15;
                this.drawDie(t, true);
                ctx.restore();
            }
        }

        // Dés
        for (const die of this.dice) {
            this.drawDie(die);
        }

        // Poussière d'impact
        for (const p of this.dust) {
            ctx.fillStyle = `rgba(220, 210, 195, ${Math.max(0, p.life) * 0.6})`;
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    drawDie(die, ghost = false) {
        const ctx = this.ctx;
        const s = this.size;
        ctx.save();
        ctx.translate(die.x, die.y);
        ctx.rotate(die.rot);

        if (!ghost) {
            // Effet 3D : décalage d'ombre
            ctx.save();
            ctx.translate(4, 4);
            ctx.fillStyle = 'rgba(0,0,0,0.18)';
            this.roundRect(ctx, -s / 2, -s / 2, s, s, 10);
            ctx.fill();
            ctx.restore();
        }

        // Face du dé — ivoire nacré avec relief
        const grad = ctx.createLinearGradient(-s / 2, -s / 2, s / 2, s / 2);
        grad.addColorStop(0, '#fffaf0');
        grad.addColorStop(0.55, '#f0e8d8');
        grad.addColorStop(1, '#cfc4ae');
        ctx.fillStyle = grad;
        this.roundRect(ctx, -s / 2, -s / 2, s, s, 10);
        ctx.fill();
        ctx.strokeStyle = '#a89878';
        ctx.lineWidth = 1.5;
        ctx.stroke();

        if (!ghost) {
            // Liseré intérieur (biseau) pour un rendu plus premium
            ctx.strokeStyle = 'rgba(255,255,255,0.5)';
            ctx.lineWidth = 1;
            this.roundRect(ctx, -s / 2 + 3, -s / 2 + 3, s - 6, s - 6, 7);
            ctx.stroke();

            // Reflet spéculaire en haut à gauche
            ctx.save();
            const sheen = ctx.createLinearGradient(-s / 2, -s / 2, 0, 0);
            sheen.addColorStop(0, 'rgba(255,255,255,0.55)');
            sheen.addColorStop(1, 'rgba(255,255,255,0)');
            ctx.fillStyle = sheen;
            this.roundRect(ctx, -s / 2, -s / 2, s * 0.6, s * 0.6, 10);
            ctx.fill();
            ctx.restore();
        }

        // Points
        ctx.fillStyle = '#242018';
        const pipR = s * 0.085;
        const o = s * 0.22;
        const pips = {
            1: [[0, 0]],
            2: [[-o, -o], [o, o]],
            3: [[-o, -o], [0, 0], [o, o]],
            4: [[-o, -o], [o, -o], [-o, o], [o, o]],
            5: [[-o, -o], [o, -o], [0, 0], [-o, o], [o, o]],
            6: [[-o, -o], [o, -o], [-o, 0], [o, 0], [-o, o], [o, o]],
        };
        for (const [px, py] of (pips[die.value] ?? [])) {
            ctx.beginPath();
            ctx.arc(px, py, pipR, 0, Math.PI * 2);
            ctx.fill();
        }

        ctx.restore();
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Roulette — roue européenne à 37 segments avec bille
// =========================================================================

class RouletteAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.cx = canvas.width / 2;
        this.cy = canvas.height / 2;
        this.outerR = Math.min(this.cx, this.cy) - 10;
        this.innerR = this.outerR * 0.55;
        this.ballR = this.outerR * 0.78;
        this.wheelAngle = 0;
        this.ballAngle = 0;
        this.running = false;
        this.onComplete = null;
        // Ordre des numéros sur une roulette européenne
        this.numbers = [0, 32, 15, 19, 4, 21, 2, 25, 17, 34, 6, 27, 13, 36, 11, 30, 8, 23, 10, 5, 24, 16, 33, 1, 20, 14, 31, 9, 22, 18, 29, 7, 28, 12, 35, 3, 26];
        this.reds = new Set([1, 3, 5, 7, 9, 12, 14, 16, 18, 19, 21, 23, 25, 27, 30, 32, 34, 36]);
        this.draw();
    }

    getColor(n) {
        if (n === 0) return '#1a8a1a';
        return this.reds.has(n) ? '#c0202a' : '#1a1a1a';
    }

    play(slot, onComplete) {
        this.onComplete = onComplete ?? null;
        // Trouver l'index du numéro dans l'ordre de la roue
        const idx = this.numbers.indexOf(slot);
        const segAngle = (Math.PI * 2) / 37;
        const TAU = Math.PI * 2;

        // --- Roue : on veut que le segment idx soit sous le pointeur (en haut, angle -π/2) ---
        // Centre du segment idx dans le repère de la roue : idx * segAngle + segAngle/2
        // Dans le repère monde après rotation : idx * segAngle + segAngle/2 + wheelAngle
        // On veut que ce soit égal à -π/2 (mod 2π)
        const targetWheelMod = (-Math.PI / 2 - idx * segAngle - segAngle / 2) % TAU;
        const currentWheelMod = this.wheelAngle % TAU;
        let wheelDelta = targetWheelMod - currentWheelMod;
        // Normaliser vers l'avant (positif)
        while (wheelDelta < 0) wheelDelta += TAU;
        const wheelSpins = 4 + Math.floor(Math.random() * 3); // 4-6 tours
        const wheelFinal = this.wheelAngle + wheelSpins * TAU + wheelDelta;

        // --- Bille : elle doit atterrir sous le pointeur (en haut, angle -π/2) ---
        // La bille tourne en sens inverse (négatif)
        const ballTargetMod = (-Math.PI / 2) % TAU;
        const currentBallMod = this.ballAngle % TAU;
        let ballDelta = ballTargetMod - currentBallMod;
        // Aller dans le sens négatif
        while (ballDelta > 0) ballDelta -= TAU;
        const ballSpins = 6 + Math.floor(Math.random() * 3); // 6-8 tours
        const ballEnd = this.ballAngle - ballSpins * TAU + ballDelta;

        this.running = true;
        this.animateTo(wheelFinal, ballEnd);
    }

    animateTo(wheelTarget, ballTarget) {
        const duration = 3500;
        const start = performance.now();
        const wheelStart = this.wheelAngle;
        const ballStart = this.ballAngle;

        const step = (now) => {
            const t = Math.min(1, (now - start) / duration);
            // Easing : cubic-bezier(0.17, 0.67, 0.12, 0.99)
            const ease = 1 - Math.pow(1 - t, 3.5);

            this.wheelAngle = wheelStart + (wheelTarget - wheelStart) * ease;
            this.ballAngle = ballStart + (ballTarget - ballStart) * ease;

            // La bille se rapproche du centre en fin de course
            this.ballRadiusOffset = ease > 0.8 ? (ease - 0.8) * 5 * this.outerR * 0.05 : 0;

            this.draw();

            if (t < 1) {
                requestAnimationFrame(step);
            } else {
                this.running = false;
                if (this.onComplete) this.onComplete();
            }
        };
        requestAnimationFrame(step);
    }

    draw() {
        const ctx = this.ctx;
        ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);

        ctx.save();
        ctx.translate(this.cx, this.cy);

        // Anneau extérieur (bois)
        ctx.fillStyle = '#3a2810';
        ctx.beginPath();
        ctx.arc(0, 0, this.outerR + 8, 0, Math.PI * 2);
        ctx.fill();

        // Segments
        ctx.save();
        ctx.rotate(this.wheelAngle);
        const segAngle = (Math.PI * 2) / 37;
        for (let i = 0; i < 37; i++) {
            const n = this.numbers[i];
            ctx.fillStyle = this.getColor(n);
            ctx.beginPath();
            ctx.moveTo(0, 0);
            ctx.arc(0, 0, this.outerR, i * segAngle, (i + 1) * segAngle);
            ctx.closePath();
            ctx.fill();

            // Numéro
            ctx.save();
            ctx.rotate(i * segAngle + segAngle / 2);
            ctx.fillStyle = '#fff';
            ctx.font = 'bold 10px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(String(n), 0, -this.outerR + 14);
            ctx.restore();
        }

        // Lignes de séparation
        ctx.strokeStyle = '#d4a040';
        ctx.lineWidth = 1;
        for (let i = 0; i < 37; i++) {
            ctx.beginPath();
            ctx.moveTo(0, 0);
            const a = i * segAngle;
            ctx.lineTo(Math.cos(a) * this.outerR, Math.sin(a) * this.outerR);
            ctx.stroke();
        }
        ctx.restore();

        // Hub central
        const hubGrad = ctx.createRadialGradient(-5, -5, 5, 0, 0, this.innerR);
        hubGrad.addColorStop(0, '#d4a040');
        hubGrad.addColorStop(1, '#8a6a20');
        ctx.fillStyle = hubGrad;
        ctx.beginPath();
        ctx.arc(0, 0, this.innerR, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = '#5a4010';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Croix centrale
        ctx.strokeStyle = '#5a4010';
        ctx.lineWidth = 3;
        ctx.beginPath();
        ctx.moveTo(-this.innerR * 0.6, 0);
        ctx.lineTo(this.innerR * 0.6, 0);
        ctx.moveTo(0, -this.innerR * 0.6);
        ctx.lineTo(0, this.innerR * 0.6);
        ctx.stroke();

        // Bille
        const ballR = this.ballR - (this.ballRadiusOffset ?? 0);
        const bx = Math.cos(this.ballAngle) * ballR;
        const by = Math.sin(this.ballAngle) * ballR;
        // Ombre
        ctx.fillStyle = 'rgba(0,0,0,0.3)';
        ctx.beginPath();
        ctx.arc(bx + 2, by + 2, 7, 0, Math.PI * 2);
        ctx.fill();
        // Bille
        const ballGrad = ctx.createRadialGradient(bx - 2, by - 2, 1, bx, by, 7);
        ballGrad.addColorStop(0, '#fff');
        ballGrad.addColorStop(1, '#aaa');
        ctx.fillStyle = ballGrad;
        ctx.beginPath();
        ctx.arc(bx, by, 7, 0, Math.PI * 2);
        ctx.fill();

        // Pointeur (en haut, fixe)
        ctx.fillStyle = '#d4a040';
        ctx.beginPath();
        ctx.moveTo(0, -this.outerR - 2);
        ctx.lineTo(-6, -this.outerR - 12);
        ctx.lineTo(6, -this.outerR - 12);
        ctx.closePath();
        ctx.fill();

        ctx.restore();
    }
}

// =========================================================================
// Machine à sous — trois rouleaux qui défilent
// =========================================================================

class SlotsAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.symbols = ['🍒', '🍋', '🔔', '⭐', '💎', '7'];
        this.symbolH = 70;
        this.reelW = 90;
        this.gap = 12;
        this.reels = [
            { offset: 0, target: 0, spinning: false, start: 0, duration: 0 },
            { offset: 0, target: 0, spinning: false, start: 0, duration: 0 },
            { offset: 0, target: 0, spinning: false, start: 0, duration: 0 },
        ];
        this.onComplete = null;
        this.finalIndices = null;
        this.sparkles = [];
        this.winGlow = 0;
        this.lightsPhase = 0;
        this.draw();
    }

    play(reelIndices, onComplete) {
        this.onComplete = onComplete ?? null;
        this.finalIndices = reelIndices;
        this.sparkles = [];
        this.winGlow = 0;
        // reelIndices = [i1, i2, i3] (index 0-5 dans this.symbols)
        // Doit être un multiple de this.symbols.length (6), sinon le symbole
        // affiché au centre se décale par rapport à l'index réellement tiré
        // par le serveur (bug constaté : 25 n'est pas un multiple de 6).
        const total = 24; // nombre de symboles à défiler
        for (let i = 0; i < 3; i++) {
            const finalIndex = reelIndices[i];
            // L'offset final doit placer finalIndex au centre
            // Chaque symbole fait this.symbolH de haut
            // On veut que le symbole finalIndex soit visible au centre
            const offset = (total + finalIndex) * this.symbolH;
            this.reels[i] = {
                offset: 0,
                target: offset,
                spinning: true,
                start: performance.now() + i * 300,
                duration: 1500 + i * 300,
            };
        }
        this.animate();
    }

    animate() {
        let allDone = true;
        this.lightsPhase += 0.12;
        for (const reel of this.reels) {
            if (!reel.spinning) continue;
            const now = performance.now();
            if (now < reel.start) { allDone = false; continue; }
            const t = Math.min(1, (now - reel.start) / reel.duration);
            const ease = 1 - Math.pow(1 - t, 3);
            reel.offset = reel.target * ease;
            reel.blur = t < 0.75 ? (1 - t / 0.75) : 0;
            if (t >= 1) {
                reel.spinning = false;
                reel.offset = reel.target;
                reel.blur = 0;
            } else {
                allDone = false;
            }
        }
        this.draw();
        if (!allDone) {
            requestAnimationFrame(() => this.animate());
        } else {
            this.celebrate();
            if (this.onComplete) this.onComplete();
        }
    }

    celebrate() {
        const [a, b, c] = this.finalIndices ?? [];
        const triple = a === b && b === c;
        const double = a === b || b === c || a === c;
        if (!triple && !double) return;
        this.winGlow = 1;
        const count = triple ? 26 : 12;
        const cx = this.canvas.width / 2;
        const cy = this.canvas.height / 2;
        for (let i = 0; i < count; i++) {
            const a2 = Math.random() * Math.PI * 2;
            const speed = 1.5 + Math.random() * (triple ? 4 : 2.5);
            this.sparkles.push({
                x: cx, y: cy,
                vx: Math.cos(a2) * speed, vy: Math.sin(a2) * speed,
                life: 1, size: 1.5 + Math.random() * 2.5,
                color: triple ? '#ffd700' : '#d4a040',
            });
        }
        const step = () => {
            this.winGlow = Math.max(0, this.winGlow - 0.02);
            for (const p of this.sparkles) {
                p.x += p.vx; p.y += p.vy; p.vy += 0.08; p.life -= 0.02;
            }
            this.sparkles = this.sparkles.filter((p) => p.life > 0);
            this.draw();
            if (this.sparkles.length || this.winGlow > 0) requestAnimationFrame(step);
        };
        step();
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        // Cadre de la machine
        const totalW = 3 * this.reelW + 2 * this.gap + 24;
        const startX = (w - totalW) / 2 + 12;
        const startY = (h - this.symbolH) / 2;
        const frameX = startX - 12;
        const frameY = startY - 12;
        const frameW = totalW;
        const frameH = this.symbolH + 24;

        // Halo de victoire derrière le cadre
        if (this.winGlow > 0) {
            const glow = ctx.createRadialGradient(w / 2, h / 2, 10, w / 2, h / 2, frameW * 0.7);
            glow.addColorStop(0, `rgba(255, 215, 0, ${this.winGlow * 0.35})`);
            glow.addColorStop(1, 'rgba(255, 215, 0, 0)');
            ctx.fillStyle = glow;
            ctx.fillRect(0, 0, w, h);
        }

        // Fond du cadre, effet chromé
        const frameGrad = ctx.createLinearGradient(frameX, frameY, frameX, frameY + frameH);
        frameGrad.addColorStop(0, '#26263a');
        frameGrad.addColorStop(0.5, '#181826');
        frameGrad.addColorStop(1, '#0e0e1a');
        ctx.fillStyle = frameGrad;
        this.roundRect(ctx, frameX, frameY, frameW, frameH, 14);
        ctx.fill();
        ctx.strokeStyle = this.winGlow > 0
            ? `rgba(255, 215, 0, ${0.6 + this.winGlow * 0.4})`
            : '#d4a040';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Ampoules de la marquise, autour du cadre
        const bulbCount = 16;
        for (let i = 0; i < bulbCount; i++) {
            const t = i / bulbCount;
            const perim = 2 * (frameW + frameH);
            const dist = t * perim;
            let bx, by;
            if (dist < frameW) { bx = frameX + dist; by = frameY; }
            else if (dist < frameW + frameH) { bx = frameX + frameW; by = frameY + (dist - frameW); }
            else if (dist < 2 * frameW + frameH) { bx = frameX + frameW - (dist - frameW - frameH); by = frameY + frameH; }
            else { bx = frameX; by = frameY + frameH - (dist - 2 * frameW - frameH); }
            const on = Math.sin(this.lightsPhase + i * 0.9) > 0;
            ctx.fillStyle = on ? '#ffe080' : 'rgba(120, 100, 40, 0.4)';
            ctx.beginPath();
            ctx.arc(bx, by, 2.4, 0, Math.PI * 2);
            ctx.fill();
        }

        // Rouleaux
        for (let r = 0; r < 3; r++) {
            const reel = this.reels[r];
            const rx = startX + r * (this.reelW + this.gap);

            // Fenêtre du rouleau
            ctx.save();
            ctx.beginPath();
            ctx.rect(rx, startY, this.reelW, this.symbolH);
            ctx.clip();

            // Fond du rouleau
            ctx.fillStyle = '#0e0e1a';
            ctx.fillRect(rx, startY, this.reelW, this.symbolH);

            // Symboles (avec flou de défilement pendant la rotation rapide)
            const offset = reel.offset % (this.symbols.length * this.symbolH);
            const baseIdx = Math.floor(offset / this.symbolH);
            const blur = reel.blur ?? 0;
            const layers = blur > 0.05 ? [-6, -3, 0, 3, 6] : [0];
            ctx.fillStyle = '#f5f0e0';
            for (const dy of layers) {
                ctx.globalAlpha = layers.length > 1 ? 0.35 : 1;
                for (let i = -1; i <= 1; i++) {
                    const symIdx = ((baseIdx + i) % this.symbols.length + this.symbols.length) % this.symbols.length;
                    const y = startY + this.symbolH / 2 + i * this.symbolH - (offset % this.symbolH) + dy * blur;
                    ctx.font = '40px sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(this.symbols[symIdx], rx + this.reelW / 2, y);
                }
            }
            ctx.globalAlpha = 1;

            // Vignette du rouleau (assombrit haut/bas pour un effet de profondeur)
            const vignette = ctx.createLinearGradient(0, startY, 0, startY + this.symbolH);
            vignette.addColorStop(0, 'rgba(0,0,0,0.55)');
            vignette.addColorStop(0.3, 'rgba(0,0,0,0)');
            vignette.addColorStop(0.7, 'rgba(0,0,0,0)');
            vignette.addColorStop(1, 'rgba(0,0,0,0.55)');
            ctx.fillStyle = vignette;
            ctx.fillRect(rx, startY, this.reelW, this.symbolH);

            ctx.restore();

            // Bordure du rouleau
            ctx.strokeStyle = '#3a3a4a';
            ctx.lineWidth = 1;
            ctx.strokeRect(rx, startY, this.reelW, this.symbolH);
        }

        // Ligne de gain
        const lineActive = this.winGlow > 0;
        ctx.strokeStyle = lineActive ? `rgba(255, 215, 0, ${0.5 + this.winGlow * 0.5})` : 'rgba(212, 160, 64, 0.4)';
        ctx.lineWidth = lineActive ? 2 : 1;
        ctx.setLineDash(lineActive ? [] : [4, 4]);
        ctx.beginPath();
        ctx.moveTo(startX - 8, startY + this.symbolH / 2);
        ctx.lineTo(startX + totalW - 12 + 8, startY + this.symbolH / 2);
        ctx.stroke();
        ctx.setLineDash([]);

        // Étincelles de victoire
        for (const p of this.sparkles) {
            ctx.fillStyle = p.color;
            ctx.globalAlpha = Math.max(0, p.life);
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.globalAlpha = 1;
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Mines — grille interactive (clic sur cases, cash-out, 3 niveaux)
// =========================================================================

class MinesAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.gridSize = 5;
        this.cellSize = 0;
        this.offsetX = 0;
        this.offsetY = 0;
        this.grid = [];
        this.gameId = null;
        this.mineCount = 0;
        this.active = false;
        this.onReveal = null;       // callback(position) quand l'utilisateur clique une case
        this.hoverCell = -1;
        this.shake = 0;
        this.flash = 0;
        this.animLoopRunning = false;

        this.canvas.addEventListener('click', (e) => this.handleClick(e));
        this.canvas.addEventListener('mousemove', (e) => this.handleHover(e));
        this.canvas.addEventListener('mouseleave', () => { this.hoverCell = -1; this.draw(); });

        this.drawIdle();
    }

    start(data) {
        this.gridSize = data.grid_size;
        this.gameId = data.game_id;
        this.mineCount = data.mine_count;
        this.active = true;
        this.shake = 0;
        this.flash = 0;
        this.cellSize = Math.floor(Math.min(this.canvas.width, this.canvas.height) / this.gridSize);
        this.offsetX = (this.canvas.width - this.cellSize * this.gridSize) / 2;
        this.offsetY = (this.canvas.height - this.cellSize * this.gridSize) / 2;
        const total = this.gridSize * this.gridSize;
        this.grid = Array.from({ length: total }, () => ({
            revealed: false,
            isMine: false,
            safe: false,
            revealStart: 0,
        }));
        this.draw();
    }

    reveal(position, isMine) {
        if (position < 0 || position >= this.grid.length) return;
        const cell = this.grid[position];
        if (cell.revealed) return;
        cell.revealed = true;
        cell.isMine = isMine;
        cell.safe = !isMine;
        cell.revealStart = performance.now();
        if (isMine) {
            this.shake = 1;
            this.flash = 1;
        }
        this.runAnimLoop();
    }

    revealAll(mines) {
        const now = performance.now();
        let i = 0;
        for (const m of mines) {
            if (m >= 0 && m < this.grid.length && !this.grid[m].revealed) {
                this.grid[m].revealed = true;
                this.grid[m].isMine = true;
                // Léger décalage en cascade pour un effet plus vivant
                this.grid[m].revealStart = now + i * 60;
                i++;
            }
        }
        this.runAnimLoop();
    }

    reset() {
        this.active = false;
        this.gameId = null;
        this.grid = [];
        this.drawIdle();
    }

    handleClick(e) {
        if (!this.active || !this.onReveal) return;
        const rect = this.canvas.getBoundingClientRect();
        const x = (e.clientX - rect.left) * (this.canvas.width / rect.width);
        const y = (e.clientY - rect.top) * (this.canvas.height / rect.height);
        const pos = this.cellAt(x, y);
        if (pos >= 0 && !this.grid[pos].revealed) {
            this.onReveal(pos);
        }
    }

    handleHover(e) {
        if (!this.active) return;
        const rect = this.canvas.getBoundingClientRect();
        const x = (e.clientX - rect.left) * (this.canvas.width / rect.width);
        const y = (e.clientY - rect.top) * (this.canvas.height / rect.height);
        const pos = this.cellAt(x, y);
        if (pos !== this.hoverCell) {
            this.hoverCell = pos;
            this.draw();
        }
    }

    cellAt(x, y) {
        const col = Math.floor((x - this.offsetX) / this.cellSize);
        const row = Math.floor((y - this.offsetY) / this.cellSize);
        if (col < 0 || col >= this.gridSize || row < 0 || row >= this.gridSize) return -1;
        return row * this.gridSize + col;
    }

    // Boucle d'animation courte, s'arrête d'elle-même une fois les tuiles
    // révélées et la secousse/flash retombés — pas de rAF perpétuel.
    runAnimLoop() {
        if (this.animLoopRunning) return;
        this.animLoopRunning = true;
        const step = () => {
            const now = performance.now();
            let stillAnimating = false;
            for (const cell of this.grid) {
                if (cell.revealed && cell.revealStart) {
                    const t = (now - cell.revealStart) / 260;
                    if (t < 1) stillAnimating = true;
                }
            }
            if (this.shake > 0) { this.shake = Math.max(0, this.shake - 0.08); stillAnimating = true; }
            if (this.flash > 0) { this.flash = Math.max(0, this.flash - 0.035); stillAnimating = true; }
            this.draw();
            if (stillAnimating) {
                requestAnimationFrame(step);
            } else {
                this.animLoopRunning = false;
            }
        };
        requestAnimationFrame(step);
    }

    drawIdle() {
        const ctx = this.ctx;
        ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
        ctx.font = '14px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = '#6a6a7a';
        ctx.fillText('Choisissez un niveau pour commencer', this.canvas.width / 2, this.canvas.height / 2);
    }

    draw() {
        const ctx = this.ctx;
        ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);

        if (!this.active || this.grid.length === 0) {
            this.drawIdle();
            return;
        }

        ctx.save();
        if (this.shake > 0) {
            const s = this.shake;
            ctx.translate((Math.random() - 0.5) * 8 * s, (Math.random() - 0.5) * 8 * s);
        }

        const now = performance.now();
        for (let r = 0; r < this.gridSize; r++) {
            for (let c = 0; c < this.gridSize; c++) {
                const idx = r * this.gridSize + c;
                const x = this.offsetX + c * this.cellSize;
                const y = this.offsetY + r * this.cellSize;
                const cell = this.grid[idx];
                const size = this.cellSize - 4;
                const hovered = idx === this.hoverCell && !cell.revealed;

                // Progression de révélation : pop avec léger rebond
                let pop = 1;
                if (cell.revealed && cell.revealStart) {
                    const t = Math.min(1, Math.max(0, (now - cell.revealStart) / 260));
                    pop = t < 1 ? this.easeOutBack(t) : 1;
                }

                ctx.save();
                ctx.translate(x + this.cellSize / 2, y + this.cellSize / 2);

                // Fond de la tuile — dégradé en relief plutôt qu'un aplat
                if (cell.revealed) {
                    ctx.scale(Math.max(0.05, pop), Math.max(0.05, pop));
                    const grad = ctx.createLinearGradient(0, -size / 2, 0, size / 2);
                    if (cell.isMine) {
                        grad.addColorStop(0, '#e04858');
                        grad.addColorStop(1, '#8a1a24');
                    } else {
                        grad.addColorStop(0, '#2fae6a');
                        grad.addColorStop(1, '#186a3e');
                    }
                    ctx.fillStyle = grad;
                } else if (hovered) {
                    const grad = ctx.createLinearGradient(0, -size / 2, 0, size / 2);
                    grad.addColorStop(0, '#3f4258');
                    grad.addColorStop(1, '#2a2c3d');
                    ctx.fillStyle = grad;
                } else {
                    const grad = ctx.createLinearGradient(0, -size / 2, 0, size / 2);
                    grad.addColorStop(0, '#2c2e40');
                    grad.addColorStop(1, '#22232f');
                    ctx.fillStyle = grad;
                }
                this.roundRect(ctx, -size / 2, -size / 2, size, size, 6);
                ctx.fill();

                // Liseré supérieur clair (biseau) pour le relief
                ctx.strokeStyle = cell.revealed
                    ? 'rgba(255,255,255,0.18)'
                    : hovered ? 'rgba(120,140,255,0.45)' : 'rgba(255,255,255,0.06)';
                ctx.lineWidth = hovered && !cell.revealed ? 2 : 1;
                ctx.stroke();

                if (!cell.revealed) {
                    ctx.restore();
                    continue;
                }

                // Halo lumineux autour de la tuile révélée
                if (pop >= 0.98) {
                    const haloColor = cell.isMine ? '224, 72, 88' : '58, 214, 140';
                    const halo = ctx.createRadialGradient(0, 0, size * 0.1, 0, 0, size * 0.75);
                    halo.addColorStop(0, `rgba(${haloColor}, 0.35)`);
                    halo.addColorStop(1, `rgba(${haloColor}, 0)`);
                    ctx.fillStyle = halo;
                    ctx.beginPath();
                    ctx.arc(0, 0, size * 0.75, 0, Math.PI * 2);
                    ctx.fill();
                }

                // Contenu
                if (cell.isMine) {
                    ctx.font = `${Math.floor(this.cellSize * 0.46)}px sans-serif`;
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillStyle = '#fff';
                    ctx.fillText('💣', 0, 1);
                } else {
                    this.drawGem(ctx, size * 0.32);
                }

                ctx.restore();
            }
        }
        ctx.restore();

        // Flash rouge plein écran à l'impact d'une mine
        if (this.flash > 0) {
            ctx.fillStyle = `rgba(200, 40, 50, ${this.flash * 0.35})`;
            ctx.fillRect(0, 0, this.canvas.width, this.canvas.height);
        }
    }

    // Gemme facettée (récompense « case sûre »), plus flatteuse qu'un simple ✓
    drawGem(ctx, r) {
        ctx.save();
        const grad = ctx.createLinearGradient(0, -r, 0, r * 0.8);
        grad.addColorStop(0, '#e8fff4');
        grad.addColorStop(0.4, '#7ef0b8');
        grad.addColorStop(1, '#1fae6a');
        ctx.fillStyle = grad;
        ctx.beginPath();
        ctx.moveTo(0, -r);
        ctx.lineTo(r * 0.8, -r * 0.15);
        ctx.lineTo(r * 0.45, r * 0.8);
        ctx.lineTo(-r * 0.45, r * 0.8);
        ctx.lineTo(-r * 0.8, -r * 0.15);
        ctx.closePath();
        ctx.fill();
        ctx.strokeStyle = 'rgba(255,255,255,0.6)';
        ctx.lineWidth = 1;
        ctx.stroke();
        // Facette centrale (reflet)
        ctx.fillStyle = 'rgba(255,255,255,0.55)';
        ctx.beginPath();
        ctx.moveTo(0, -r);
        ctx.lineTo(r * 0.25, -r * 0.15);
        ctx.lineTo(0, r * 0.1);
        ctx.lineTo(-r * 0.25, -r * 0.15);
        ctx.closePath();
        ctx.fill();
        ctx.restore();
    }

    easeOutBack(t) {
        const c1 = 1.70158;
        const c3 = c1 + 1;
        return 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Crash — courbe qui monte puis explose
// =========================================================================

class CrashAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.crashPoint = 1;
        this.target = 1;
        this.win = false;
        this.currentMult = 1.0;
        this.exploded = false;
        this.running = false;
        this.rocketY = 0;       // position verticale de la fusée (0 = sol)
        this.smokeParticles = [];
        this.debrisParticles = [];
        this.trail = [];        // trajectoire parcourue, dessinée comme un graphe
        this.shake = 0;
        this.stars = [];
        // Générer des étoiles fixes pour le fond
        for (let i = 0; i < 40; i++) {
            this.stars.push({
                x: Math.random() * canvas.width,
                y: Math.random() * canvas.height,
                r: Math.random() * 1.5 + 0.3,
                twinkle: Math.random() * Math.PI * 2,
            });
        }
        this.draw();
    }

    play(data, onComplete) {
        this.onComplete = onComplete ?? null;
        this.crashPoint = data.crash_point;
        this.target = data.target;
        this.win = data.win;
        this.currentMult = 1.0;
        this.running = true;
        this.exploded = false;
        this.rocketY = 0;
        this.smokeParticles = [];
        this.debrisParticles = [];
        this.trail = [];
        this.shake = 0;
        this.animate();
    }

    animate() {
        const duration = 2600;
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / duration);
            // Courbe accélérée (le multiplicateur grimpe lentement puis
            // s'emballe) plutôt qu'une décélération — plus proche du
            // ressenti d'un vrai crash qui monte en tension.
            const ease = Math.pow(t, 2.1);

            if (this.win) {
                this.currentMult = 1 + (this.target - 1) * ease;
            } else {
                this.currentMult = 1 + (this.crashPoint - 1) * ease;
                if (t >= 1) this.exploded = true;
            }

            // La fusée monte proportionnellement au multiplicateur
            const maxMult = Math.max(this.crashPoint, this.target, 2);
            this.rocketY = ((this.currentMult - 1) / (maxMult - 1));

            // Construire la trajectoire (graphe façon « stock chart »)
            if (this.running && !this.exploded) {
                this.trail.push({ t, mult: this.currentMult });
            }

            // Ajouter des particules de fumée
            if (this.running && !this.exploded) {
                const rocketScreenY = this.canvas.height - 40 - this.rocketY * (this.canvas.height - 80);
                this.smokeParticles.push({
                    x: this.canvas.width / 2 + (Math.random() - 0.5) * 8,
                    y: rocketScreenY + 20,
                    vx: (Math.random() - 0.5) * 1.5,
                    vy: 1 + Math.random() * 1.5,
                    life: 1,
                    size: 4 + Math.random() * 6,
                });
            }

            // Mettre à jour les particules
            for (const p of this.smokeParticles) {
                p.x += p.vx;
                p.y += p.vy;
                p.life -= 0.02;
                p.size += 0.3;
            }
            this.smokeParticles = this.smokeParticles.filter(p => p.life > 0);

            // Si explosion, ajouter des débris + secousse de caméra
            if (this.exploded && this.debrisParticles.length === 0) {
                this.shake = 1;
                const rx = this.canvas.width / 2;
                const ry = this.canvas.height - 40 - this.rocketY * (this.canvas.height - 80);
                for (let i = 0; i < 24; i++) {
                    const angle = Math.random() * Math.PI * 2;
                    const speed = 2 + Math.random() * 4.5;
                    this.debrisParticles.push({
                        x: rx,
                        y: ry,
                        vx: Math.cos(angle) * speed,
                        vy: Math.sin(angle) * speed - 2,
                        life: 1,
                        size: 2 + Math.random() * 4,
                    });
                }
            }

            for (const p of this.debrisParticles) {
                p.x += p.vx;
                p.y += p.vy;
                p.vy += 0.15;
                p.life -= 0.015;
            }
            this.debrisParticles = this.debrisParticles.filter(p => p.life > 0);
            if (this.shake > 0) this.shake = Math.max(0, this.shake - 0.05);

            this.draw();

            if (t < 1 || this.debrisParticles.length > 0 || this.shake > 0) {
                requestAnimationFrame(step);
            } else {
                this.running = false;
                this.draw();
                if (this.onComplete) this.onComplete();
            }
        };
        requestAnimationFrame(step);
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        ctx.save();
        if (this.shake > 0) {
            ctx.translate((Math.random() - 0.5) * 10 * this.shake, (Math.random() - 0.5) * 10 * this.shake);
        }

        // Fond : dégradé ciel/espace
        const bgGrad = ctx.createLinearGradient(0, 0, 0, h);
        bgGrad.addColorStop(0, '#050510');
        bgGrad.addColorStop(0.5, '#0e0e1a');
        bgGrad.addColorStop(1, '#1a1a2a');
        ctx.fillStyle = bgGrad;
        ctx.fillRect(0, 0, w, h);

        // Étoiles
        const time = performance.now() / 1000;
        for (const s of this.stars) {
            const alpha = 0.3 + 0.4 * Math.sin(s.twinkle + time * 2);
            ctx.fillStyle = `rgba(255,255,255,${alpha})`;
            ctx.beginPath();
            ctx.arc(s.x, s.y, s.r, 0, Math.PI * 2);
            ctx.fill();
        }

        // Sol
        const groundY = h - 40;
        const groundGrad = ctx.createLinearGradient(0, groundY, 0, h);
        groundGrad.addColorStop(0, '#3a2a1a');
        groundGrad.addColorStop(1, '#1a1a0a');
        ctx.fillStyle = groundGrad;
        ctx.fillRect(0, groundY, w, 40);
        // Ligne de sol
        ctx.strokeStyle = '#5a4a2a';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(0, groundY);
        ctx.lineTo(w, groundY);
        ctx.stroke();

        // Échelle graduée à gauche
        const maxMult = Math.max(this.crashPoint, this.target, 2);
        const plotH = h - 80;
        ctx.strokeStyle = '#2a2a3a';
        ctx.lineWidth = 1;
        ctx.fillStyle = '#5a5a6a';
        ctx.font = '9px sans-serif';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        for (let m = 1; m <= maxMult; m++) {
            const y = groundY - ((m - 1) / (maxMult - 1)) * plotH;
            ctx.beginPath();
            ctx.moveTo(0, y);
            ctx.lineTo(w, y);
            ctx.stroke();
            ctx.fillText('×' + m, 4, y - 5);
        }

        // Trajectoire (graphe) : courbe qui monte, remplissage dégradé sous la courbe
        const rocketX = w / 2;
        if (this.trail.length > 1) {
            const points = this.trail.map((p) => ({
                x: rocketX - (1 - p.t) * (rocketX - 20),
                y: groundY - ((p.mult - 1) / (maxMult - 1)) * plotH,
            }));

            ctx.save();
            ctx.beginPath();
            ctx.moveTo(points[0].x, groundY);
            for (const pt of points) ctx.lineTo(pt.x, pt.y);
            ctx.lineTo(points[points.length - 1].x, groundY);
            ctx.closePath();
            const fillColor = this.exploded ? '192, 32, 42' : this.win ? '80, 176, 80' : '212, 160, 64';
            const fillGrad = ctx.createLinearGradient(0, 0, 0, groundY);
            fillGrad.addColorStop(0, `rgba(${fillColor}, 0.28)`);
            fillGrad.addColorStop(1, `rgba(${fillColor}, 0)`);
            ctx.fillStyle = fillGrad;
            ctx.fill();

            ctx.beginPath();
            ctx.moveTo(points[0].x, points[0].y);
            for (const pt of points) ctx.lineTo(pt.x, pt.y);
            ctx.strokeStyle = this.exploded ? '#e04858' : this.win ? '#50c060' : '#e8b850';
            ctx.lineWidth = 2.5;
            ctx.lineJoin = 'round';
            ctx.shadowColor = ctx.strokeStyle;
            ctx.shadowBlur = 8;
            ctx.stroke();
            ctx.shadowBlur = 0;
            ctx.restore();
        }

        // Particules de fumée (derrière la fusée)
        for (const p of this.smokeParticles) {
            ctx.fillStyle = `rgba(180,180,200,${p.life * 0.4})`;
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
            ctx.fill();
        }

        // Position de la fusée
        const rocketY = groundY - this.rocketY * plotH;

        // Flamme du réacteur (si en vol et pas explosé)
        if (this.running && !this.exploded && this.rocketY > 0.01) {
            const flameLen = 15 + Math.random() * 8;
            const flameGrad = ctx.createLinearGradient(rocketX, rocketY + 15, rocketX, rocketY + 15 + flameLen);
            flameGrad.addColorStop(0, '#ffea00');
            flameGrad.addColorStop(0.4, '#ff8800');
            flameGrad.addColorStop(1, 'rgba(255,0,0,0)');
            ctx.fillStyle = flameGrad;
            ctx.beginPath();
            ctx.moveTo(rocketX - 6, rocketY + 15);
            ctx.lineTo(rocketX + 6, rocketY + 15);
            ctx.lineTo(rocketX + 3, rocketY + 15 + flameLen);
            ctx.lineTo(rocketX - 3, rocketY + 15 + flameLen);
            ctx.closePath();
            ctx.fill();

            // Flamme intérieure
            const innerGrad = ctx.createLinearGradient(rocketX, rocketY + 15, rocketX, rocketY + 15 + flameLen * 0.6);
            innerGrad.addColorStop(0, '#fff');
            innerGrad.addColorStop(1, 'rgba(255,234,0,0)');
            ctx.fillStyle = innerGrad;
            ctx.beginPath();
            ctx.moveTo(rocketX - 3, rocketY + 15);
            ctx.lineTo(rocketX + 3, rocketY + 15);
            ctx.lineTo(rocketX + 1, rocketY + 15 + flameLen * 0.6);
            ctx.lineTo(rocketX - 1, rocketY + 15 + flameLen * 0.6);
            ctx.closePath();
            ctx.fill();
        }

        // Dessiner la fusée
        if (!this.exploded) {
            this.drawRocket(rocketX, rocketY);
        }

        // Débris après explosion
        for (const p of this.debrisParticles) {
            ctx.fillStyle = `rgba(255,${Math.floor(100 + p.life * 100)},0,${p.life})`;
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
            ctx.fill();
        }

        // Multiplicateur courant (grand, au centre, avec halo pulsé)
        const multColor = this.exploded ? '#c0202a' : (this.win ? '#50b050' : '#d4a040');
        const pulse = 0.5 + 0.5 * Math.sin(time * 4);
        if (this.running && !this.exploded) {
            ctx.save();
            ctx.shadowColor = multColor;
            ctx.shadowBlur = 12 + pulse * 10;
            ctx.fillStyle = multColor;
            ctx.font = 'bold 32px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(`×${this.currentMult.toFixed(2)}`, w / 2, 40);
            ctx.restore();
        } else {
            ctx.fillStyle = multColor;
            ctx.font = 'bold 32px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(`×${this.currentMult.toFixed(2)}`, w / 2, 40);
        }

        if (this.exploded) {
            ctx.font = 'bold 22px sans-serif';
            ctx.fillStyle = '#c0202a';
            ctx.fillText('💥 CRASH', w / 2, 70);
        } else if (!this.running && this.rocketY > 0.01) {
            // État final gagnant
            ctx.font = 'bold 18px sans-serif';
            ctx.fillStyle = '#50b050';
            ctx.fillText('Cible atteinte !', w / 2, 70);
        }

        // Si au repos (pas encore joué), afficher un message
        if (!this.running && this.rocketY < 0.01 && !this.exploded) {
            ctx.fillStyle = '#5a5a6a';
            ctx.font = '13px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('Choisissez un multiplicateur cible et lancez', w / 2, h / 2 + 20);
        }

        ctx.restore();

        // Flash rouge à l'explosion
        if (this.exploded && this.shake > 0.1) {
            ctx.fillStyle = `rgba(200, 40, 50, ${this.shake * 0.25})`;
            ctx.fillRect(0, 0, w, h);
        }
    }

    drawRocket(cx, cy) {
        const ctx = this.ctx;

        ctx.save();
        ctx.translate(cx, cy);

        // Corps de la fusée (blanc)
        ctx.fillStyle = '#e8e8e8';
        ctx.beginPath();
        ctx.moveTo(0, -20);          // pointe
        ctx.lineTo(7, -5);            // côté droit haut
        ctx.lineTo(7, 12);            // côté droit bas
        ctx.lineTo(-7, 12);           // côté gauche bas
        ctx.lineTo(-7, -5);           // côté gauche haut
        ctx.closePath();
        ctx.fill();
        ctx.strokeStyle = '#aaa';
        ctx.lineWidth = 1;
        ctx.stroke();

        // Hublot
        ctx.fillStyle = '#4aa0ff';
        ctx.beginPath();
        ctx.arc(0, -2, 3.5, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = '#888';
        ctx.lineWidth = 1;
        ctx.stroke();

        // Aileron gauche
        ctx.fillStyle = '#c0202a';
        ctx.beginPath();
        ctx.moveTo(-7, 5);
        ctx.lineTo(-13, 15);
        ctx.lineTo(-7, 15);
        ctx.closePath();
        ctx.fill();
        ctx.strokeStyle = '#800';
        ctx.lineWidth = 1;
        ctx.stroke();

        // Aileron droit
        ctx.fillStyle = '#c0202a';
        ctx.beginPath();
        ctx.moveTo(7, 5);
        ctx.lineTo(13, 15);
        ctx.lineTo(7, 15);
        ctx.closePath();
        ctx.fill();
        ctx.strokeStyle = '#800';
        ctx.stroke();

        // Bande rouge
        ctx.fillStyle = '#c0202a';
        ctx.fillRect(-7, 4, 14, 2);

        ctx.restore();
    }
}

// =========================================================================
// Plinko — bille qui tombe à travers des clous
// =========================================================================

class PlinkoAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.rows = 10;
        this.ballX = canvas.width / 2;
        this.ballY = -20;
        this.targetPosition = 0;
        this.multiplier = 0;
        this.path = [];
        this.rowStep = 0;
        this.draw();
    }

    play(data, onComplete) {
        this.onComplete = onComplete ?? null;
        this.targetPosition = data.position;
        this.multiplier = data.multiplier;

        // Construire un chemin qui arrive à la position cible.
        // À chaque rangée, la bille va à gauche (0) ou à droite (1).
        // La position finale = nombre de "droite" cumulés.
        // On construit donc targetPosition "droite" répartis sur 10 rangées,
        // le reste en "gauche".
        const rights = [];
        for (let i = 0; i < this.rows; i++) rights.push(0);
        let placed = 0;
        while (placed < this.targetPosition) {
            const idx = Math.floor(Math.random() * this.rows);
            if (rights[idx] === 0) { rights[idx] = 1; placed++; }
        }
        this.path = rights;

        // Position de départ : centre du canvas, en haut
        this.ballX = this.canvas.width / 2;
        this.ballY = 20;
        this.rowStep = 0;
        this.animate();
    }

    animate() {
        const rowH = (this.canvas.height - 60) / this.rows;
        const nailSpacing = (this.canvas.width - 40) / (this.rows + 1);

        // Position du clou de départ pour cette rangée
        // À la rangée r, il y a r+1 clous. La bille est sur le clou n° "droiteCount"
        // où droiteCount = nombre de "droite" accumulés jusqu'à maintenant.
        let rightCount = 0;
        for (let i = 0; i < this.rowStep; i++) {
            if (this.path[i] === 1) rightCount++;
        }

        // Position du clou actuel dans la rangée rowStep
        const currentNailRow = this.rowStep;
        const currentNailCount = currentNailRow + 1;
        const currentNailIndex = rightCount; // index du clou dans la rangée

        // Position du clou suivant (après aller à gauche ou droite)
        const direction = this.path[this.rowStep] ?? 0; // 1 = droite, 0 = gauche
        const nextNailRow = this.rowStep + 1;
        const nextNailCount = nextNailRow + 1;
        const nextNailIndex = direction === 1 ? rightCount + 1 : rightCount;

        // Coordonnées X des clous
        const currentNailsStartX = this.canvas.width / 2 - (currentNailCount - 1) * nailSpacing / 2;
        const currentNailX = currentNailsStartX + currentNailIndex * nailSpacing;

        const nextNailsStartX = this.canvas.width / 2 - (nextNailCount - 1) * nailSpacing / 2;
        const nextNailX = nextNailsStartX + nextNailIndex * nailSpacing;

        const startX = this.ballX;
        const startY = this.ballY;
        const targetX = nextNailX;
        const targetY = 30 + (this.rowStep + 1) * rowH + rowH / 2;

        const duration = 180;
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / duration);
            const ease = t * t;
            this.ballX = startX + (targetX - startX) * ease;
            this.ballY = startY + (targetY - startY) * ease;
            this.draw();

            if (t < 1) {
                requestAnimationFrame(step);
            } else {
                this.rowStep++;
                if (this.rowStep < this.rows) {
                    this.animate();
                } else {
                    this.draw();
                    if (this.onComplete) this.onComplete();
                }
            }
        };
        requestAnimationFrame(step);
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        // Fond
        ctx.fillStyle = '#0e0e1a';
        ctx.fillRect(0, 0, w, h);

        // Clous
        const rowH = (h - 60) / this.rows;
        const nailSpacing = (w - 40) / (this.rows + 1);
        for (let r = 0; r < this.rows; r++) {
            const nailCount = r + 1;
            const startX = w / 2 - (nailCount - 1) * nailSpacing / 2;
            for (let n = 0; n < nailCount; n++) {
                const x = startX + n * nailSpacing;
                const y = 30 + r * rowH + rowH / 2;
                ctx.fillStyle = '#5a5a6a';
                ctx.beginPath();
                ctx.arc(x, y, 3, 0, Math.PI * 2);
                ctx.fill();
            }
        }

        // Multiplicateurs en bas
        const multipliers = [5, 2, 1, 0.5, 0.3, 0.2, 0.3, 0.5, 1, 2, 5];
        const slotW = (w - 20) / 11;
        for (let i = 0; i < 11; i++) {
            const x = 10 + i * slotW;
            const m = multipliers[i];
            ctx.fillStyle = m >= 2 ? '#50b050' : m >= 1 ? '#d4a040' : '#3a3a4a';
            this.roundRect(ctx, x + 2, h - 25, slotW - 4, 20, 4);
            ctx.fill();
            ctx.fillStyle = '#fff';
            ctx.font = 'bold 10px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(`×${m}`, x + slotW / 2, h - 15);
        }

        // Bille
        if (this.ballY > 20) {
            ctx.fillStyle = 'rgba(0,0,0,0.3)';
            ctx.beginPath();
            ctx.arc(this.ballX + 2, this.ballY + 2, 6, 0, Math.PI * 2);
            ctx.fill();
            const grad = ctx.createRadialGradient(this.ballX - 2, this.ballY - 2, 1, this.ballX, this.ballY, 6);
            grad.addColorStop(0, '#fff');
            grad.addColorStop(1, '#d4a040');
            ctx.fillStyle = grad;
            ctx.beginPath();
            ctx.arc(this.ballX, this.ballY, 6, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Scratch Card — grille 3×3 qui se gratte
// =========================================================================

class ScratchAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.grid = [0,0,0,0,0,0,0,0,0];
        this.symbols = ['💎', '7', '🔔', '⭐', '🍒', '🍋'];
        this.revealed = Array(9).fill(false);
        this.winLine = null;
        this.revealStep = 0;
        this.draw();
    }

    play(data, onComplete) {
        this.onComplete = onComplete ?? null;
        this.grid = data.grid;
        this.winLine = data.win_line;
        this.symbols = data.symbols;
        this.revealed = Array(9).fill(false);
        this.revealStep = 0;
        this.animateReveal();
    }

    animateReveal() {
        if (this.revealStep < 9) {
            this.revealed[this.revealStep] = true;
            this.revealStep++;
            this.draw();
            setTimeout(() => this.animateReveal(), 120);
        } else {
            this.draw();
            if (this.onComplete) this.onComplete();
        }
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        const cellSize = Math.min(w, h) / 3;
        const offsetX = (w - cellSize * 3) / 2;
        const offsetY = (h - cellSize * 3) / 2;

        for (let r = 0; r < 3; r++) {
            for (let c = 0; c < 3; c++) {
                const idx = r * 3 + c;
                const x = offsetX + c * cellSize;
                const y = offsetY + r * cellSize;

                // Fond de la case
                ctx.fillStyle = this.revealed[idx] ? '#1a1a2a' : '#3a3a4a';
                this.roundRect(ctx, x + 4, y + 4, cellSize - 8, cellSize - 8, 8);
                ctx.fill();
                ctx.strokeStyle = '#5a5a6a';
                ctx.lineWidth = 2;
                ctx.stroke();

                if (this.revealed[idx]) {
                    // Symbole
                    const symIdx = this.grid[idx];
                    const sym = this.symbols[symIdx] ?? '?';
                    ctx.font = `${Math.floor(cellSize * 0.4)}px sans-serif`;
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';

                    // Surligner la ligne gagnante
                    if (this.winLine && this.winLine.includes(idx)) {
                        ctx.fillStyle = '#50b050';
                    } else {
                        ctx.fillStyle = '#fff';
                    }
                    ctx.fillText(sym, x + cellSize / 2, y + cellSize / 2);
                } else {
                    // Effet "grattage"
                    ctx.fillStyle = '#6a6a7a';
                    ctx.font = `${Math.floor(cellSize * 0.3)}px sans-serif`;
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText('?', x + cellSize / 2, y + cellSize / 2);
                }
            }
        }
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Blackjack — cartes distribuées une par une
// =========================================================================

class BlackjackAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.player = [];
        this.dealer = [];
        this.playerTotal = 0;
        this.dealerTotal = 0;
        this.dealStep = 0;
        this.draw();
    }

    play(data, onComplete) {
        this.onComplete = onComplete ?? null;
        this.player = data.player;
        this.dealer = data.dealer;
        this.playerTotal = data.player_total;
        this.dealerTotal = data.dealer_total;
        this.dealStep = 0;
        this.animateDeal();
    }

    animateDeal() {
        const totalCards = this.player.length + this.dealer.length;
        if (this.dealStep < totalCards) {
            this.dealStep++;
            this.draw();
            setTimeout(() => this.animateDeal(), 250);
        } else {
            this.draw();
            if (this.onComplete) this.onComplete();
        }
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        ctx.fillStyle = '#0a3a1a';
        ctx.fillRect(0, 0, w, h);

        const cardW = 50;
        const cardH = 70;

        // Croupier (en haut)
        ctx.fillStyle = '#fff';
        ctx.font = 'bold 12px sans-serif';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.fillText('Croupier:', 10, 10);

        const dealerShown = Math.min(this.dealStep, this.dealer.length);
        for (let i = 0; i < dealerShown; i++) {
            const x = 80 + i * (cardW + 5);
            const y = 10;
            this.drawCard(x, y, cardW, cardH, this.dealer[i]);
        }
        if (dealerShown === this.dealer.length) {
            ctx.fillStyle = '#fff';
            ctx.font = 'bold 16px sans-serif';
            ctx.textAlign = 'right';
            ctx.fillText(`${this.dealerTotal}`, w - 10, 30);
        }

        // Joueur (en bas)
        ctx.fillStyle = '#fff';
        ctx.font = 'bold 12px sans-serif';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'bottom';
        ctx.fillText('Vous:', 10, h - 10);

        const playerShown = Math.min(Math.max(0, this.dealStep - this.dealer.length), this.player.length);
        for (let i = 0; i < playerShown; i++) {
            const x = 80 + i * (cardW + 5);
            const y = h - cardH - 10;
            this.drawCard(x, y, cardW, cardH, this.player[i]);
        }
        if (playerShown === this.player.length) {
            ctx.fillStyle = '#fff';
            ctx.font = 'bold 16px sans-serif';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'bottom';
            ctx.fillText(`${this.playerTotal}`, w - 10, h - 30);
        }
    }

    drawCard(x, y, w, h, value) {
        const ctx = this.ctx;
        // Ombre
        ctx.fillStyle = 'rgba(0,0,0,0.3)';
        this.roundRect(ctx, x + 2, y + 2, w, h, 6);
        ctx.fill();
        // Carte
        ctx.fillStyle = '#fff';
        this.roundRect(ctx, x, y, w, h, 6);
        ctx.fill();
        ctx.strokeStyle = '#aaa';
        ctx.lineWidth = 1;
        ctx.stroke();
        // Valeur
        ctx.fillStyle = value === 1 ? '#c0202a' : '#1a1a1a';
        ctx.font = 'bold 20px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        const display = value === 1 ? 'A' : String(value);
        ctx.fillText(display, x + w / 2, y + h / 2);
        // Coin
        ctx.font = 'bold 10px sans-serif';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.fillText(display, x + 4, y + 4);
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Wheel of Fortune — roue à 8 segments qui tourne
// =========================================================================

class WheelAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.cx = canvas.width / 2;
        this.cy = canvas.height / 2;
        this.radius = Math.min(this.cx, this.cy) - 10;
        this.angle = 0;
        this.draw();
    }

    play(data, onComplete) {
        this.onComplete = onComplete ?? null;
        this.segment = data.segment;
        this.multiplier = data.multiplier;
        this.multipliers = [0, 1, 1.5, 2, 0, 1, 1.5, 2.5];
        const segAngle = (Math.PI * 2) / 8;
        const targetAngle = this.segment * segAngle + segAngle / 2;
        const spins = 4 + Math.random() * 2;
        const finalAngle = this.angle + spins * Math.PI * 2 + (Math.PI * 2 - targetAngle);
        this.animateTo(finalAngle);
    }

    animateTo(target) {
        const duration = 3000;
        const start = performance.now();
        const startAngle = this.angle;
        const step = (now) => {
            const t = Math.min(1, (now - start) / duration);
            const ease = 1 - Math.pow(1 - t, 3.5);
            this.angle = startAngle + (target - startAngle) * ease;
            this.draw();
            if (t < 1) requestAnimationFrame(step);
            else { if (this.onComplete) this.onComplete(); }
        };
        requestAnimationFrame(step);
    }

    draw() {
        const ctx = this.ctx;
        ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
        ctx.save();
        ctx.translate(this.cx, this.cy);

        const multipliers = [0, 1, 1.5, 2, 0, 1, 1.5, 2.5];
        const segAngle = (Math.PI * 2) / 8;
        const colors = ['#c0202a', '#3a3a4a', '#d4a040', '#50b050', '#c0202a', '#3a3a4a', '#d4a040', '#50b050'];

        ctx.save();
        ctx.rotate(this.angle);
        for (let i = 0; i < 8; i++) {
            ctx.fillStyle = colors[i];
            ctx.beginPath();
            ctx.moveTo(0, 0);
            ctx.arc(0, 0, this.radius, i * segAngle, (i + 1) * segAngle);
            ctx.closePath();
            ctx.fill();
            ctx.strokeStyle = '#d4a040';
            ctx.lineWidth = 1;
            ctx.stroke();

            // Texte
            ctx.save();
            ctx.rotate(i * segAngle + segAngle / 2);
            ctx.fillStyle = '#fff';
            ctx.font = 'bold 14px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(`×${multipliers[i]}`, 0, -this.radius + 20);
            ctx.restore();
        }
        ctx.restore();

        // Centre
        ctx.fillStyle = '#d4a040';
        ctx.beginPath();
        ctx.arc(0, 0, 15, 0, Math.PI * 2);
        ctx.fill();

        // Pointeur (en haut)
        ctx.fillStyle = '#fff';
        ctx.beginPath();
        ctx.moveTo(0, -this.radius - 2);
        ctx.lineTo(-8, -this.radius - 15);
        ctx.lineTo(8, -this.radius - 15);
        ctx.closePath();
        ctx.fill();

        ctx.restore();
    }
}

// =========================================================================
// Higher / Lower — deux cartes qui se retournent
// =========================================================================

class HigherLowerAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.card1 = 0;
        this.card2 = 0;
        this.flipProgress = 0;
        this.draw();
    }

    play(data, onComplete) {
        this.onComplete = onComplete ?? null;
        this.card1 = data.card1;
        this.card2 = data.card2;
        this.flipProgress = 0;
        this.animate();
    }

    animate() {
        const duration = 1500;
        const start = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - start) / duration);
            this.flipProgress = t;
            this.draw();
            if (t < 1) requestAnimationFrame(step);
            else { if (this.onComplete) this.onComplete(); }
        };
        requestAnimationFrame(step);
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        const cardW = 80;
        const cardH = 120;
        const gap = 40;
        const totalW = cardW * 2 + gap;
        const startX = (w - totalW) / 2;
        const startY = (h - cardH) / 2;

        // Carte 1 (visible si > 0, sinon dos)
        const reveal1 = this.card1 > 0 ? 1 : 0;
        this.drawCard(startX, startY, cardW, cardH, this.card1, reveal1);

        // Carte 2 (se révèle progressivement)
        const reveal2 = this.card2 > 0 ? Math.min(1, this.flipProgress * 1.5) : 0;
        this.drawCard(startX + cardW + gap, startY, cardW, cardH, this.card2, reveal2);

        // Flèche
        if (this.flipProgress > 0.3) {
            ctx.fillStyle = '#d4a040';
            ctx.font = 'bold 24px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('→', startX + cardW + gap / 2, startY + cardH / 2);
        }
    }

    drawCard(x, y, w, h, value, reveal) {
        const ctx = this.ctx;
        const scaleX = Math.max(0.02, Math.abs(Math.cos(reveal * Math.PI)));

        ctx.save();
        ctx.translate(x + w / 2, y + h / 2);
        ctx.scale(scaleX, 1);

        if (reveal < 0.5) {
            // Dos de carte
            ctx.fillStyle = '#3a3a4a';
            this.roundRect(ctx, -w / 2, -h / 2, w, h, 8);
            ctx.fill();
            ctx.strokeStyle = '#5a5a6a';
            ctx.lineWidth = 2;
            ctx.stroke();
            ctx.fillStyle = '#5a5a6a';
            ctx.font = 'bold 30px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('?', 0, 0);
        } else {
            // Face
            ctx.fillStyle = '#fff';
            this.roundRect(ctx, -w / 2, -h / 2, w, h, 8);
            ctx.fill();
            ctx.strokeStyle = '#aaa';
            ctx.lineWidth = 2;
            ctx.stroke();
            ctx.fillStyle = '#1a1a1a';
            ctx.font = 'bold 36px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(String(value), 0, 0);
        }
        ctx.restore();
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Keno — 40 numéros, 20 tirés, les correspondances s'illuminent
// =========================================================================

class KenoAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.picks = new Set();
        this.drawn = [];
        this.matches = 0;
        this.drawStep = 0;
        this.drawnSet = new Set();
        this.draw();
    }

    play(data, onComplete) {
        this.onComplete = onComplete ?? null;
        this.picks = new Set(data.picks);
        this.drawn = data.drawn;
        this.matches = data.matches;
        this.drawStep = 0;
        this.drawnSet = new Set();
        this.animateDraw();
    }

    animateDraw() {
        if (this.drawStep < this.drawn.length) {
            this.drawnSet.add(this.drawn[this.drawStep]);
            this.drawStep++;
            this.draw();
            setTimeout(() => this.animateDraw(), 100);
        } else {
            this.draw();
            if (this.onComplete) this.onComplete();
        }
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        const cols = 10;
        const rows = 4;
        const cellW = Math.min((w - 20) / cols, 30);
        const cellH = cellW;
        const startX = (w - cols * cellW) / 2;
        const startY = (h - rows * cellH) / 2;

        for (let i = 0; i < 40; i++) {
            const r = Math.floor(i / cols);
            const c = i % cols;
            const x = startX + c * cellW;
            const y = startY + r * cellH;
            const num = i + 1;
            const isPicked = this.picks.has(num);
            const isDrawn = this.drawnSet.has(num);
            const isMatch = isPicked && isDrawn;

            if (isMatch) {
                ctx.fillStyle = '#50b050';
            } else if (isPicked) {
                ctx.fillStyle = '#d4a040';
            } else if (isDrawn) {
                ctx.fillStyle = '#3a3a4a';
            } else {
                ctx.fillStyle = '#2a2a3a';
            }
            this.roundRect(ctx, x + 1, y + 1, cellW - 2, cellH - 2, 4);
            ctx.fill();
            ctx.strokeStyle = '#4a4a5a';
            ctx.lineWidth = 1;
            ctx.stroke();

            ctx.fillStyle = isMatch || isPicked ? '#fff' : '#8a8a9a';
            ctx.font = 'bold 11px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(String(num), x + cellW / 2, y + cellH / 2);
        }
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Lucky Boxes — 3 coffres qui s'ouvrent
// =========================================================================

class LuckyBoxesAnimation {
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.boxes = [0, 0, 0];
        this.totalMultiplier = 0;
        this.openStep = 0;
        this.draw();
    }

    play(data, onComplete) {
        this.onComplete = onComplete ?? null;
        this.boxes = data.boxes;
        this.totalMultiplier = data.total_multiplier;
        this.openStep = 0;
        this.animateOpen();
    }

    animateOpen() {
        if (this.openStep < 3) {
            this.openStep++;
            this.draw();
            setTimeout(() => this.animateOpen(), 500);
        } else {
            this.draw();
            if (this.onComplete) this.onComplete();
        }
    }

    draw() {
        const ctx = this.ctx;
        const w = this.canvas.width;
        const h = this.canvas.height;
        ctx.clearRect(0, 0, w, h);

        const boxW = 80;
        const boxH = 100;
        const gap = 30;
        const totalW = 3 * boxW + 2 * gap;
        const startX = (w - totalW) / 2;
        const startY = (h - boxH) / 2;

        for (let i = 0; i < 3; i++) {
            const x = startX + i * (boxW + gap);
            const y = startY;
            const opened = i < this.openStep;
            const mult = this.boxes[i] ?? 0;

            if (opened) {
                // Coffre ouvert
                ctx.fillStyle = '#3a2a1a';
                this.roundRect(ctx, x, y, boxW, boxH, 8);
                ctx.fill();
                ctx.strokeStyle = '#d4a040';
                ctx.lineWidth = 2;
                ctx.stroke();

                // Contenu
                if (mult > 0) {
                    ctx.fillStyle = '#50b050';
                    ctx.font = 'bold 24px sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(`×${mult}`, x + boxW / 2, y + boxH / 2);
                } else {
                    ctx.fillStyle = '#6a6a7a';
                    ctx.font = 'bold 20px sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText('✗', x + boxW / 2, y + boxH / 2);
                }
            } else {
                // Coffre fermé
                const grad = ctx.createLinearGradient(x, y, x, y + boxH);
                grad.addColorStop(0, '#8a6a20');
                grad.addColorStop(1, '#5a4010');
                ctx.fillStyle = grad;
                this.roundRect(ctx, x, y, boxW, boxH, 8);
                ctx.fill();
                ctx.strokeStyle = '#d4a040';
                ctx.lineWidth = 2;
                ctx.stroke();

                // Cadenas
                ctx.fillStyle = '#d4a040';
                ctx.font = 'bold 30px sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText('🎁', x + boxW / 2, y + boxH / 2);
            }
        }
    }

    roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }
}

// =========================================================================
// Initialisation et branchement des formulaires
// =========================================================================

const animations = {};

function getAnimation(game) {
    if (animations[game]) return animations[game];
    // Jeux supplémentaires (games-extra.js) : déléguer leur création
    if (window.GamesExtra && typeof window.GamesExtra.getAnimation === 'function') {
        const extra = window.GamesExtra.getAnimation(game);
        if (extra) {
            animations[game] = extra;
            return extra;
        }
    }
    const canvas = document.querySelector(`[data-canvas="${game}"]`);
    if (!canvas) return null;
    switch (game) {
        case 'coinflip': animations[game] = new CoinFlipAnimation(canvas); break;
        case 'dice': animations[game] = new DiceAnimation(canvas); break;
        case 'roulette': animations[game] = new RouletteAnimation(canvas); break;
        case 'slots': animations[game] = new SlotsAnimation(canvas); break;
        case 'mines': animations[game] = new MinesAnimation(canvas); break;
        case 'crash': animations[game] = new CrashAnimation(canvas); break;
        case 'plinko': animations[game] = new PlinkoAnimation(canvas); break;
        case 'scratch': animations[game] = new ScratchAnimation(canvas); break;
        case 'blackjack': animations[game] = new BlackjackAnimation(canvas); break;
        case 'wheel': animations[game] = new WheelAnimation(canvas); break;
        case 'higher_lower': animations[game] = new HigherLowerAnimation(canvas); break;
        case 'keno': animations[game] = new KenoAnimation(canvas); break;
        case 'lucky_boxes': animations[game] = new LuckyBoxesAnimation(canvas); break;
    }
    return animations[game];
}

// --- Pile ou Face ---
const coinflipForm = document.querySelector('[data-game-form="coinflip"]');
if (coinflipForm) {
    coinflipForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? 'pile';
        const anim = getAnimation('coinflip');
        clearResult('coinflip');
        disableForm(coinflipForm, true);

        const result = await playGame(coinflipForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('coinflip', result.cost);
            if (anim && result.ok && result.data?.side) {
                anim.play(result.data.side, () => {
                    showResultWithCost('coinflip', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(coinflipForm, false);
                });
            } else {
                showResultWithCost('coinflip', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(coinflipForm, false);
            }
        } else {
            disableForm(coinflipForm, false);
        }
    });
}

// --- Dés ---
const diceForm = document.querySelector('[data-game-form="dice"]');
if (diceForm) {
    diceForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? '7';
        const anim = getAnimation('dice');
        clearResult('dice');
        disableForm(diceForm, true);

        const result = await playGame(diceForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('dice', result.cost);
            if (anim && result.ok && result.data?.die1) {
                anim.play(result.data.die1, result.data.die2, () => {
                    showResultWithCost('dice', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(diceForm, false);
                });
            } else {
                showResultWithCost('dice', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(diceForm, false);
            }
        } else {
            disableForm(diceForm, false);
        }
    });
}

// --- Roulette ---
const rouletteForm = document.querySelector('[data-game-form="roulette"]');
if (rouletteForm) {
    rouletteForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? 'rouge';
        const anim = getAnimation('roulette');
        clearResult('roulette');
        disableForm(rouletteForm, true);

        const result = await playGame(rouletteForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('roulette', result.cost);
            if (anim && result.ok && result.data?.slot !== undefined) {
                anim.play(result.data.slot, () => {
                    showResultWithCost('roulette', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(rouletteForm, false);
                });
            } else {
                showResultWithCost('roulette', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(rouletteForm, false);
            }
        } else {
            disableForm(rouletteForm, false);
        }
    });
}

// --- Machine à sous ---
const slotsForm = document.querySelector('[data-game-form="slots"]');
if (slotsForm) {
    slotsForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getAnimation('slots');
        clearResult('slots');
        disableForm(slotsForm, true);

        const result = await playGame(slotsForm);
        if (result) {
            if (result.ok && result.cost) showPending('slots', result.cost);
            if (anim && result.ok && result.data?.reels) {
                anim.play(result.data.reels, () => {
                    showResultWithCost('slots', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(slotsForm, false);
                });
            } else {
                showResultWithCost('slots', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(slotsForm, false);
            }
        } else {
            disableForm(slotsForm, false);
        }
    });
}

// --- Mines (interactif) ---
const minesForm = document.querySelector('[data-game-form="mines"]');
const minesPlayPanel = document.querySelector('[data-mines-phase="play"]');
const minesStartPanel = document.querySelector('[data-mines-phase="start"]');
const minesCashoutBtn = document.querySelector('[data-mines-cashout]');
const minesRestartBtn = document.querySelector('[data-mines-restart]');
const minesMultDisplay = document.querySelector('[data-mines-multiplier]');
const minesSafeDisplay = document.querySelector('[data-mines-safe]');

let minesGameState = null; // { gameId, level, gridSize, mineCount, cost }

if (minesForm) {
    minesForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.minesLevel ?? '1';
        const anim = getAnimation('mines');
        clearResult('mines');
        disableForm(minesForm, true);

        const result = await playGame(minesForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('mines', result.cost);
            if (result.ok && result.data?.game_id) {
                // Partie démarrée : passer en phase de jeu
                minesGameState = {
                    gameId: result.data.game_id,
                    level: result.data.level,
                    gridSize: result.data.grid_size,
                    mineCount: result.data.mine_count,
                    cost: result.cost,
                };
                if (anim) {
                    anim.start(result.data);
                    anim.onReveal = (pos) => revealMinesCell(pos);
                }
                if (minesStartPanel) minesStartPanel.hidden = true;
                if (minesPlayPanel) minesPlayPanel.hidden = false;
                if (minesMultDisplay) minesMultDisplay.textContent = '×1,00';
                if (minesSafeDisplay) minesSafeDisplay.textContent = '0 case(s) sûre(s)';
                showResult('mines', "Niveau " + result.data.level + " : cliquez les cases pour révéler. Bonne chance !", false);
                if (result.balance !== undefined) updateBalance(result.balance);
            } else {
                showResultWithCost('mines', result);
                if (result.balance !== undefined) updateBalance(result.balance);
            }
            disableForm(minesForm, false);
        } else {
            disableForm(minesForm, false);
        }
    });
}

async function revealMinesCell(position) {
    if (!minesGameState) return;
    const anim = getAnimation('mines');
    const csrf = document.querySelector('[data-csrf]')?.dataset.csrf ?? '';

    try {
        const response = await fetch('/mini-jeux/mines/reveler', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'Accept': 'application/json',
            },
            body: new URLSearchParams({
                '_token': csrf,
                'game_id': String(minesGameState.gameId),
                'position': String(position),
            }),
        });

        if (!response.ok) return;
        const ct = response.headers.get('content-type') ?? '';
        if (!ct.includes('application/json')) return;
        const result = await response.json();

        if (!result.ok) {
            showResult('mines', result.message, false);
            return;
        }

        const data = result.data;
        if (data.is_mine) {
            // Game over : révéler toutes les mines
            if (anim) {
                anim.reveal(data.position, true);
                if (data.mines) anim.revealAll(data.mines);
            }
            showResultWithCost('mines', result);
            if (result.balance !== undefined) updateBalance(result.balance);
            endMinesGame();
        } else if (data.status === 'cashed_out') {
            // Toutes les cases sûres révélées → encaissement automatique
            if (anim) anim.reveal(data.position, false);
            if (data.mines) anim.revealAll(data.mines);
            showResultWithCost('mines', result);
            if (result.balance !== undefined) updateBalance(result.balance);
            endMinesGame();
        } else {
            // Case sûre : continuer
            if (anim) anim.reveal(data.position, false);
            if (minesMultDisplay) minesMultDisplay.textContent = '×' + String(data.multiplier).replace('.', ',');
            if (minesSafeDisplay) minesSafeDisplay.textContent = data.safe_count + ' case(s) sûre(s)';
            if (result.balance !== undefined) updateBalance(result.balance);
            window.SoundFX?.play('reveal');
        }
    } catch {
        // Erreur réseau : ignorer
    }
}

if (minesCashoutBtn) {
    minesCashoutBtn.addEventListener('click', async () => {
        if (!minesGameState) return;
        const csrf = document.querySelector('[data-csrf]')?.dataset.csrf ?? '';

        minesCashoutBtn.disabled = true;
        try {
            const response = await fetch('/mini-jeux/mines/encaisser', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/json',
                },
                body: new URLSearchParams({
                    '_token': csrf,
                    'game_id': String(minesGameState.gameId),
                }),
            });

            if (!response.ok) return;
            const ct = response.headers.get('content-type') ?? '';
            if (!ct.includes('application/json')) return;
            const result = await response.json();

            if (result.ok) {
                const anim = getAnimation('mines');
                if (anim && result.data?.mines) anim.revealAll(result.data.mines);
                showResultWithCost('mines', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                endMinesGame();
            } else {
                showResult('mines', result.message, false);
            }
        } catch {
            // Erreur réseau
        }
        minesCashoutBtn.disabled = false;
    });
}

if (minesRestartBtn) {
    minesRestartBtn.addEventListener('click', () => {
        endMinesGame();
        clearResult('mines');
    });
}

function endMinesGame() {
    minesGameState = null;
    const anim = getAnimation('mines');
    if (anim) anim.active = false;
    if (minesPlayPanel) minesPlayPanel.hidden = true;
    if (minesStartPanel) minesStartPanel.hidden = false;
    if (minesCashoutBtn) minesCashoutBtn.disabled = false;
}

// --- Crash ---
const crashForm = document.querySelector('[data-game-form="crash"]');
if (crashForm) {
    const crashSlider = crashForm.querySelector('[data-choice-input="crash"]');
    const crashDisplay = crashForm.querySelector('[data-choice-display="crash"]');
    if (crashSlider && crashDisplay) {
        crashSlider.addEventListener('input', () => {
            crashDisplay.textContent = '×' + crashSlider.value;
        });
    }
    crashForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = crashForm.querySelector('[name="choice"]')?.value ?? '2';
        const anim = getAnimation('crash');
        clearResult('crash');
        disableForm(crashForm, true);

        const result = await playGame(crashForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('crash', result.cost);
            if (anim && result.ok && result.data?.crash_point !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('crash', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(crashForm, false);
                });
            } else {
                showResultWithCost('crash', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(crashForm, false);
            }
        } else {
            disableForm(crashForm, false);
        }
    });
}

// --- Plinko ---
const plinkoForm = document.querySelector('[data-game-form="plinko"]');
if (plinkoForm) {
    plinkoForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getAnimation('plinko');
        clearResult('plinko');
        disableForm(plinkoForm, true);

        const result = await playGame(plinkoForm);
        if (result) {
            if (result.ok && result.cost) showPending('plinko', result.cost);
            if (anim && result.ok && result.data?.position !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('plinko', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(plinkoForm, false);
                });
            } else {
                showResultWithCost('plinko', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(plinkoForm, false);
            }
        } else {
            disableForm(plinkoForm, false);
        }
    });
}

// --- Scratch ---
const scratchForm = document.querySelector('[data-game-form="scratch"]');
if (scratchForm) {
    scratchForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getAnimation('scratch');
        clearResult('scratch');
        disableForm(scratchForm, true);

        const result = await playGame(scratchForm);
        if (result) {
            if (result.ok && result.cost) showPending('scratch', result.cost);
            if (anim && result.ok && result.data?.grid) {
                anim.play(result.data, () => {
                    showResultWithCost('scratch', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(scratchForm, false);
                });
            } else {
                showResultWithCost('scratch', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(scratchForm, false);
            }
        } else {
            disableForm(scratchForm, false);
        }
    });
}

// --- Blackjack ---
const blackjackForm = document.querySelector('[data-game-form="blackjack"]');
if (blackjackForm) {
    blackjackForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? 'stand';
        const anim = getAnimation('blackjack');
        clearResult('blackjack');
        disableForm(blackjackForm, true);

        const result = await playGame(blackjackForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('blackjack', result.cost);
            if (anim && result.ok && result.data?.player) {
                anim.play(result.data, () => {
                    showResultWithCost('blackjack', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(blackjackForm, false);
                });
            } else {
                showResultWithCost('blackjack', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(blackjackForm, false);
            }
        } else {
            disableForm(blackjackForm, false);
        }
    });
}

// --- Wheel ---
const wheelForm = document.querySelector('[data-game-form="wheel"]');
if (wheelForm) {
    wheelForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getAnimation('wheel');
        clearResult('wheel');
        disableForm(wheelForm, true);

        const result = await playGame(wheelForm);
        if (result) {
            if (result.ok && result.cost) showPending('wheel', result.cost);
            if (anim && result.ok && result.data?.segment !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('wheel', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(wheelForm, false);
                });
            } else {
                showResultWithCost('wheel', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(wheelForm, false);
            }
        } else {
            disableForm(wheelForm, false);
        }
    });
}

// --- Higher / Lower ---
const higherLowerForm = document.querySelector('[data-game-form="higher_lower"]');
if (higherLowerForm) {
    higherLowerForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = e.submitter?.dataset.choice ?? 'higher';
        const anim = getAnimation('higher_lower');
        clearResult('higher_lower');
        disableForm(higherLowerForm, true);

        const result = await playGame(higherLowerForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('higher_lower', result.cost);
            if (anim && result.ok && result.data?.card1 !== undefined) {
                anim.play(result.data, () => {
                    showResultWithCost('higher_lower', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(higherLowerForm, false);
                });
            } else {
                showResultWithCost('higher_lower', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(higherLowerForm, false);
            }
        } else {
            disableForm(higherLowerForm, false);
        }
    });
}

// --- Keno ---
const kenoForm = document.querySelector('[data-game-form="keno"]');
if (kenoForm) {
    const kenoGrid = kenoForm.querySelector('[data-keno-grid]');
    const kenoInput = kenoForm.querySelector('[data-keno-input]');
    const kenoSubmit = kenoForm.querySelector('[data-keno-submit]');
    const selected = new Set();

    if (kenoGrid) {
        kenoGrid.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-keno-num]');
            if (!btn) return;
            const num = btn.dataset.kenoNum;
            if (selected.has(num)) {
                selected.delete(num);
                btn.classList.remove('games__keno-btn--selected');
            } else if (selected.size < 5) {
                selected.add(num);
                btn.classList.add('games__keno-btn--selected');
            }
            kenoInput.value = Array.from(selected).join(',');
            if (kenoSubmit) kenoSubmit.disabled = selected.size !== 5;
        });
    }

    kenoForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const choice = kenoInput?.value ?? '';
        if (selected.size !== 5) return;
        const anim = getAnimation('keno');
        clearResult('keno');
        disableForm(kenoForm, true);

        const result = await playGame(kenoForm, choice);
        if (result) {
            if (result.ok && result.cost) showPending('keno', result.cost);
            if (anim && result.ok && result.data?.picks) {
                anim.play(result.data, () => {
                    showResultWithCost('keno', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(kenoForm, false);
                });
            } else {
                showResultWithCost('keno', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(kenoForm, false);
            }
        } else {
            disableForm(kenoForm, false);
        }
    });
}

// --- Lucky Boxes ---
const luckyBoxesForm = document.querySelector('[data-game-form="lucky_boxes"]');
if (luckyBoxesForm) {
    luckyBoxesForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const anim = getAnimation('lucky_boxes');
        clearResult('lucky_boxes');
        disableForm(luckyBoxesForm, true);

        const result = await playGame(luckyBoxesForm);
        if (result) {
            if (result.ok && result.cost) showPending('lucky_boxes', result.cost);
            if (anim && result.ok && result.data?.boxes) {
                anim.play(result.data, () => {
                    showResultWithCost('lucky_boxes', result);
                    if (result.balance !== undefined) updateBalance(result.balance);
                    disableForm(luckyBoxesForm, false);
                });
            } else {
                showResultWithCost('lucky_boxes', result);
                if (result.balance !== undefined) updateBalance(result.balance);
                disableForm(luckyBoxesForm, false);
            }
        } else {
            disableForm(luckyBoxesForm, false);
        }
    });
}

// =========================================================================
// Partage des fonctions utilitaires avec games-extra.js (14 nouveaux jeux)
// =========================================================================

window.GamesShared = {
    getAnimation,
    playGame,
    updateBalance,
    showResult,
    showPending,
    showResultWithCost,
    clearResult,
    disableForm,
    switchTo,
};