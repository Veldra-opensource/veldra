/**
 * Hit & Run vu du staff : décompte en direct du seed restant.
 *
 * Le serveur donne le reste relevé par le tracker au chargement ; pour un
 * membre en seed, le reste baisse d'une minute chaque minute. Même format
 * que format_duration() côté PHP.
 */
'use strict';

(function () {
    const cellules = document.querySelectorAll('[data-seed-countdown]');

    if (cellules.length === 0) {
        return;
    }

    const debut = Date.now();

    const formater = (secondes) => {
        if (secondes <= 0) {
            return '0 min';
        }

        const jours = Math.floor(secondes / 86400);

        if (jours >= 1) {
            const heures = Math.floor((secondes % 86400) / 3600);

            return heures > 0 ? `${jours} j ${heures} h` : `${jours} j`;
        }

        const heures = Math.floor(secondes / 3600);

        if (heures >= 1) {
            return `${heures} h`;
        }

        return `${Math.max(1, Math.floor(secondes / 60))} min`;
    };

    const actualiser = () => {
        const ecoule = Math.floor((Date.now() - debut) / 1000);

        cellules.forEach((cellule) => {
            const reste = Number.parseInt(cellule.dataset.seedCountdown, 10) - ecoule;
            cellule.textContent = formater(reste);
        });
    };

    setInterval(actualiser, 60000);
})();
