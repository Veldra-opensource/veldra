/**
 * Voyant d'état du tracker : vérifié en arrière-plan au chargement, puis
 * toutes les minutes tant que l'onglet est visible. Le serveur garde l'état
 * 30 s pour tous les visiteurs : ce rythme ne sollicite pas le tracker.
 */

const INTERVALLE = 60000;

const LIBELLES = {
    online: 'Tracker en ligne',
    offline: 'Tracker hors ligne',
};

export function initTrackerStatus() {
    const voyant = document.querySelector('[data-tracker-status]');

    if (voyant === null) {
        return;
    }

    const libelle = voyant.querySelector('[data-tracker-status-label]');

    const appliquer = (etat, details) => {
        voyant.classList.remove('tracker-status--online', 'tracker-status--offline', 'tracker-status--checking');
        voyant.classList.add(`tracker-status--${etat}`);
        libelle.textContent = LIBELLES[etat];
        voyant.title = details;
    };

    const verifier = async () => {
        try {
            const reponse = await fetch('/tracker/etat', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const etat = await reponse.json();

            if (!reponse.ok) {
                return;
            }

            if (etat.online) {
                appliquer('online', `Le tracker fonctionne : vos clients peuvent annoncer. ${etat.peers} pair(s) connecté(s). Vérifié à ${etat.checked_at}.`);
            } else {
                appliquer('offline', `Le tracker ne répond pas : les téléchargements et le seed ne sont pas comptés pour le moment. Vérifié à ${etat.checked_at}.`);
            }
        } catch {
            // Le site injoignable n'apprend rien sur le tracker : on garde l'état affiché.
        }
    };

    verifier();
    window.setInterval(() => {
        if (!document.hidden) {
            verifier();
        }
    }, INTERVALLE);
}
