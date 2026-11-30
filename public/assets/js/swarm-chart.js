/**
 * Graphique d'activité de l'essaim.
 *
 * Dessine deux courbes (seeders + leechers) sur un canvas, à partir des données
 * passées en attributs data-. Les jours sans relevé (releve: false) sont
 * marqués par une discontinuité : la courbe s'interrompt au lieu de relier
 * artificiellement deux points distants.
 */
(function () {
    'use strict';

    const canvases = document.querySelectorAll('canvas[data-swarm-chart]');

    canvases.forEach(function (canvas) {
        if (!(canvas instanceof HTMLCanvasElement)) return;

        const seeders = JSON.parse(canvas.dataset.seeders || '[]');
        const leechers = JSON.parse(canvas.dataset.leechers || '[]');
        const releve = JSON.parse(canvas.dataset.releve || '[]');

        drawSwarmChart(canvas, seeders, leechers, releve);
    });

    /**
     * @param {HTMLCanvasElement} canvas
     * @param {number[]} seeders
     * @param {number[]} leechers
     * @param {boolean[]} releve
     */
    function drawSwarmChart(canvas, seeders, leechers, releve) {
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        // Adaptation DPI : le canvas reste net sur les écrans Retina.
        const dpr = window.devicePixelRatio || 1;
        const cssW = canvas.clientWidth || 280;
        const cssH = canvas.clientHeight || 140;
        canvas.width = cssW * dpr;
        canvas.height = cssH * dpr;
        ctx.scale(dpr, dpr);

        const w = cssW;
        const h = cssH;
        const padLeft = 8;
        const padRight = 8;
        const padTop = 10;
        const padBottom = 18;
        const plotW = w - padLeft - padRight;
        const plotH = h - padTop - padBottom;

        const n = seeders.length;
        if (n === 0) return;

        const maxVal = Math.max(1, ...seeders, ...leechers);

        // Fond
        ctx.clearRect(0, 0, w, h);

        // Lignes de repère horizontales
        const styles = getComputedStyle(document.documentElement);
        const colorGrid = styles.getPropertyValue('--border-color').trim() || '#2a2f3a';
        const colorSeeders = styles.getPropertyValue('--color-seeders').trim() || '#22c55e';
        const colorLeechers = styles.getPropertyValue('--color-leechers').trim() || '#ef4444';
        const colorText = styles.getPropertyValue('--text-muted').trim() || '#6b7280';

        ctx.strokeStyle = colorGrid;
        ctx.lineWidth = 1;
        for (let i = 0; i <= 2; i++) {
            const y = padTop + (plotH / 2) * i;
            ctx.beginPath();
            ctx.moveTo(padLeft, y);
            ctx.lineTo(w - padRight, y);
            ctx.stroke();
        }

        // Étiquette de valeur max
        ctx.fillStyle = colorText;
        ctx.font = '10px sans-serif';
        ctx.textAlign = 'left';
        ctx.fillText(String(maxVal), padLeft + 2, padTop + 8);

        // Courbe des seeders
        drawSeries(ctx, seeders, releve, n, plotW, plotH, padLeft, padTop, maxVal, colorSeeders);

        // Courbe des leechers
        drawSeries(ctx, leechers, releve, n, plotW, plotH, padLeft, padTop, maxVal, colorLeechers);
    }

    /**
     * Dessine une série en reliant les points relevés. Les jours non relevés
     * interrompent la courbe : on lève le stylo et on le repose au prochain
     * point valide.
     */
    function drawSeries(ctx, values, releve, n, plotW, plotH, padLeft, padTop, maxVal, color) {
        ctx.strokeStyle = color;
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        let drawing = false;

        for (let i = 0; i < n; i++) {
            if (!releve[i]) {
                drawing = false;
                continue;
            }

            const x = padLeft + (n === 1 ? plotW / 2 : (plotW / (n - 1)) * i);
            const y = padTop + plotH - (values[i] / maxVal) * plotH;

            if (!drawing) {
                ctx.moveTo(x, y);
                drawing = true;
            } else {
                ctx.lineTo(x, y);
            }
        }

        ctx.stroke();
    }
})();