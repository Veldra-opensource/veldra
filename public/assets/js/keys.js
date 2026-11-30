/**
 * Régénération des clés personnelles.
 *
 * Les deux clés — announce et RSS — coupent quelque chose en se renouvelant :
 * l'une arrête les torrents en cours, l'autre le flux d'un agrégateur. Le mot
 * de passe est donc demandé au moment du geste, dans une fenêtre partagée,
 * plutôt que par un champ posé à demeure dans la page qu'on finit par remplir
 * sans lire.
 */
export function initKeyRegeneration() {
    const modale = document.querySelector('[data-key-modal]');

    if (modale === null || typeof modale.showModal !== 'function') {
        return;
    }

    const formulaire = modale.querySelector('[data-key-form]');
    const titre = modale.querySelector('[data-key-title]');
    const detail = modale.querySelector('[data-key-detail]');
    const motDePasse = modale.querySelector('input[name="current_password"]');

    if (formulaire === null) {
        return;
    }

    document.querySelectorAll('[data-key-regen]').forEach((bouton) => {
        bouton.addEventListener('click', () => {
            formulaire.action = bouton.dataset.action ?? '';

            if (titre !== null) {
                titre.textContent = bouton.dataset.titre ?? 'Régénérer la clé';
            }

            if (detail !== null) {
                detail.textContent = bouton.dataset.detail ?? '';
            }

            // Le champ repart vide à chaque ouverture : un mot de passe laissé
            // dans le formulaire serait resoumis par la fenêtre suivante.
            if (motDePasse !== null) {
                motDePasse.value = '';
            }

            modale.showModal();
            motDePasse?.focus();
        });
    });

    modale.querySelectorAll('[data-key-close]').forEach((bouton) => {
        bouton.addEventListener('click', () => modale.close());
    });

    // Le champ est vidé aussi à la fermeture, y compris par Échap.
    modale.addEventListener('close', () => {
        if (motDePasse !== null) {
            motDePasse.value = '';
        }
    });
}
