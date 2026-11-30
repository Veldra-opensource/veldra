/**
 * Décor animé de la page 404.
 *
 * Un essaim de particules (constellation + « torrents » flottants) dessiné en
 * canvas, aux couleurs du thème, derrière un dragon SVG qui traverse l'écran
 * en battant des ailes (animations CSS dans errors.css).
 *
 * Tout est coupé en cas de mouvement réduit (préférence système ou choix du
 * site) : le canvas affiche une image fixe, le dragon reste posé.
 */
(function () {
    'use strict';

    const root = document.documentElement;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
        || root.hasAttribute('data-reduce-motion');

    const canvas = document.querySelector('canvas[data-error-canvas]');

    if (canvas) {
        initSwarm(canvas);
    }

    /**
     * L'essaim : des points qui dérivent lentement, reliés quand ils se
     * croisent, et de petits « torrents » (paquets de morceaux) qui flottent.
     * Les couleurs sont relues à chaque changement de thème.
     */
    function initSwarm(element) {
        const ctx = element.getContext('2d');
        if (!ctx) return;

        let particles = [];
        let torrents = [];
        let width = 0;
        let height = 0;
        let rafId = 0;
        let running = true;

        let colors = readColors();

        // Le thème peut changer en direct (theme.js) : on recolore sans
        // recréer les particules.
        const observer = new MutationObserver(() => {
            colors = readColors();
        });
        observer.observe(root, { attributes: true, attributeFilter: ['data-theme', 'data-custom-color'] });

        resize();

        window.addEventListener('resize', resize);
        document.addEventListener('visibilitychange', () => {
            running = !document.hidden;

            if (running) {
                loop();
            } else if (rafId) {
                cancelAnimationFrame(rafId);
                rafId = 0;
            }
        });

        if (reducedMotion) {
            draw();
            return;
        }

        loop();

        function resize() {
            // À pleine densité, le canvas d'un écran 2x/4K demande plusieurs
            // millions de pixels à repeindre à chaque frame — sans gain
            // visible pour des points et des traits flous. Plafonner à 1.5
            // divise le coût par deux tout en gardant un rendu net.
            const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
            width = element.clientWidth;
            height = element.clientHeight;

            element.width = Math.max(1, Math.round(width * dpr));
            element.height = Math.max(1, Math.round(height * dpr));
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            seedParticles();
            seedTorrents();

            if (reducedMotion) {
                draw();
            }
        }

        function seedParticles() {
            const count = Math.min(90, Math.max(40, Math.floor((width * height) / 16000)));
            particles = [];

            for (let i = 0; i < count; i += 1) {
                particles.push({
                    x: Math.random() * width,
                    y: Math.random() * height,
                    vx: (Math.random() - 0.5) * 0.35,
                    vy: (Math.random() - 0.5) * 0.35,
                    r: 1 + Math.random() * 1.6,
                    accent: Math.random() < 0.3,
                });
            }
        }

        function seedTorrents() {
            const count = Math.min(12, Math.max(6, Math.floor(width / 220)));
            torrents = [];

            for (let i = 0; i < count; i += 1) {
                torrents.push({
                    x: Math.random() * width,
                    y: Math.random() * height,
                    vx: (Math.random() - 0.5) * 0.4,
                    vy: (Math.random() - 0.5) * 0.25,
                    size: 9 + Math.random() * 9,
                    tilt: (Math.random() - 0.5) * 0.9,
                    spin: (Math.random() - 0.5) * 0.012,
                    accent: Math.random() < 0.4,
                });
            }
        }

        function loop() {
            if (!running) return;
            draw();
            move();
            rafId = requestAnimationFrame(loop);
        }

        function move() {
            particles.forEach((p) => {
                p.x += p.vx;
                p.y += p.vy;

                if (p.x < -4) p.x = width + 4;
                if (p.x > width + 4) p.x = -4;
                if (p.y < -4) p.y = height + 4;
                if (p.y > height + 4) p.y = -4;
            });

            torrents.forEach((t) => {
                t.x += t.vx;
                t.y += t.vy;
                t.tilt += t.spin;

                if (t.x < -24) t.x = width + 24;
                if (t.x > width + 24) t.x = -24;
                if (t.y < -20) t.y = height + 20;
                if (t.y > height + 20) t.y = -20;
            });
        }

        function draw() {
            ctx.clearRect(0, 0, width, height);

            // Couleurs figées pour cette image : les réallouer pour chaque
            // paire de particules coûtait cher à chaque frame.
            const linkColor = withAlpha(colors.primary, 0.1);
            const lineColor = withAlpha(colors.primary, 1);

            // Liens entre particules proches : l'essaim se maille comme un
            // swarm qui se cherche. Tout est tracé d'un seul tenant.
            ctx.lineWidth = 1;
            ctx.strokeStyle = linkColor;
            ctx.beginPath();

            const linkDistanceSquared = 110 * 110;

            for (let i = 0; i < particles.length; i += 1) {
                for (let j = i + 1; j < particles.length; j += 1) {
                    const dx = particles[i].x - particles[j].x;
                    const dy = particles[i].y - particles[j].y;

                    if (dx * dx + dy * dy < linkDistanceSquared) {
                        ctx.moveTo(particles[i].x, particles[i].y);
                        ctx.lineTo(particles[j].x, particles[j].y);
                    }
                }
            }

            ctx.stroke();

            // Les points, groupés par couleur : deux tracés au lieu d'un par
            // particule, donc deux « fill » au lieu d'une centaine.
            ctx.globalAlpha = 0.55;
            drawPoints(colors.primary, false);
            drawPoints(colors.accent, true);
            ctx.globalAlpha = 1;

            // Les « torrents » : un petit paquet de morceaux qui flotte.
            torrents.forEach((t) => {
                const half = t.size / 2;

                ctx.save();
                ctx.translate(t.x, t.y);
                ctx.rotate(t.tilt);
                ctx.strokeStyle = t.accent ? colors.accent : lineColor;
                ctx.globalAlpha = 0.5;
                ctx.lineWidth = 1.4;

                ctx.strokeRect(-half, -half * 0.7, t.size, t.size * 0.7);

                // Les « morceaux » : deux traits parallèles dans le paquet.
                ctx.beginPath();
                ctx.moveTo(-half + 3, -half * 0.7 + 3);
                ctx.lineTo(half - 3, -half * 0.7 + 3);
                ctx.moveTo(-half + 3, -half * 0.7 + 7);
                ctx.lineTo(half - 3, -half * 0.7 + 7);
                ctx.stroke();

                ctx.restore();
            });
            ctx.globalAlpha = 1;
        }

        /**
         * Tous les points d'une couleur en un seul tracé : moveTo avant
         * chaque arc évite que le remplissage ne les relie entre eux.
         *
         * @param {string} color
         * @param {boolean} accent
         */
        function drawPoints(color, accent) {
            let hasPoint = false;

            ctx.fillStyle = color;
            ctx.beginPath();

            particles.forEach((p) => {
                if (p.accent === accent) {
                    hasPoint = true;
                    ctx.moveTo(p.x + p.r, p.y);
                    ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                }
            });

            if (hasPoint) {
                ctx.fill();
            }
        }
    }

    /**
     * Ajoute un canal alpha à une couleur rgb().
     *
     * @param {string} rgb Couleur au format rgb(r, g, b).
     * @param {number} alpha Opacité entre 0 et 1.
     * @returns {string}
     */
    function withAlpha(rgb, alpha) {
        return rgb.replace('rgb(', 'rgba(').replace(')', `, ${alpha})`);
    }

    /**
     * Couleurs du thème courant, lues depuis les tokens CSS. Les classes des
     * particules et des liens sont dérivées : une seule source de vérité.
     *
     * @returns {{primary: string, accent: string}}
     */
    function readColors() {
        const style = getComputedStyle(root);
        const read = (name) => {
            const value = style.getPropertyValue(name).trim();

            // Les couleurs du thème sont des hexadécimaux (#rrggbb) : on
            // convertit en rgb() pour pouvoir y accoler un alpha.
            if (/^#[0-9a-f]{6}$/i.test(value)) {
                const r = parseInt(value.slice(1, 3), 16);
                const g = parseInt(value.slice(3, 5), 16);
                const b = parseInt(value.slice(5, 7), 16);
                return `rgb(${r}, ${g}, ${b})`;
            }

            return value;
        };

        return {
            primary: read('--color-primary'),
            accent: read('--color-accent'),
        };
    }
})();
