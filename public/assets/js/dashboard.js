/**
 * Animations du tableau de bord.
 *
 * Jauges et compteurs partent de zéro pour rendre la valeur lisible dans son
 * évolution. La préférence système « réduire les animations » est respectée :
 * on affiche alors directement la valeur finale.
 */

const REDUCED_MOTION = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Couleur de la jauge selon l'état du ratio, en écho au CSS. */
const GAUGE_COLORS = {
    bon: 'var(--color-success)',
    moyen: 'var(--color-warning)',
    faible: 'var(--color-danger)',
    neutre: 'var(--color-text-muted)',
};

/** Anime les jauges circulaires de 0 jusqu'à leur valeur. */
export function initGauges() {
    document.querySelectorAll('[data-gauge]').forEach((gauge) => {
        const target = Number(gauge.dataset.gauge) || 0;
        gauge.style.setProperty('--gauge-color', GAUGE_COLORS[gauge.dataset.state] ?? GAUGE_COLORS.neutre);

        if (REDUCED_MOTION) {
            gauge.style.setProperty('--gauge', String(target));
            return;
        }

        gauge.style.setProperty('--gauge', '0');
        requestAnimationFrame(() => {
            gauge.style.setProperty('--gauge', String(target));
        });
    });
}

/** Anime les barres de progression depuis zéro. */
export function initProgressBars() {
    document.querySelectorAll('[data-progress]').forEach((bar) => {
        const target = bar.dataset.progress;

        if (REDUCED_MOTION) {
            bar.style.setProperty('--progress', target);
            return;
        }

        bar.style.setProperty('--progress', '0');
        requestAnimationFrame(() => {
            bar.style.setProperty('--progress', target);
        });
    });
}

/**
 * Compteurs animés.
 *
 * Interpolation avec ralentissement final : le chiffre se pose au lieu de
 * s'arrêter net.
 */
export function initCounters() {
    if (REDUCED_MOTION) {
        return;
    }

    document.querySelectorAll('[data-counter]').forEach((element) => {
        const target = Number(element.dataset.counter);

        if (!Number.isFinite(target) || target === 0) {
            return;
        }

        const decimals = Number(element.dataset.decimals ?? 0);
        const duration = 900;
        const start = performance.now();
        const formatter = new Intl.NumberFormat('fr-FR', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        });

        const step = (now) => {
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - (1 - progress) ** 3;

            element.textContent = formatter.format(target * eased);

            if (progress < 1) {
                requestAnimationFrame(step);
            }
        };

        requestAnimationFrame(step);
    });
}

export function initDashboard() {
    initGauges();
    initProgressBars();
    initCounters();
}
