/**
 * Page Donation : modale de confirmation avant chaque don.
 *
 * Une vraie fenêtre `<dialog>` plutôt que `window.confirm()` : elle résume
 * l'offre, la durée, le montant et laisse choisir le moyen de paiement. La
 * soumission réelle du formulaire n'a lieu qu'au clic sur « Confirmer ».
 */
export function initDonationModal() {
    const modale = document.querySelector('[data-donation-modal]');

    if (modale === null || typeof modale.showModal !== 'function') {
        return;
    }

    const offre = modale.querySelector('[data-modal-offer]');
    const duree = modale.querySelector('[data-modal-duration]');
    const montant = modale.querySelector('[data-modal-amount]');
    const fermer = modale.querySelector('[data-modal-close]');
    const confirmer = modale.querySelector('[data-modal-confirm]');
    const moyens = modale.querySelector('[data-modal-methods]');
    const aucunMoyen = modale.querySelector('[data-modal-none]');

    let formulaireActif = null;

    const fermerModale = () => {
        modale.close();
        formulaireActif = null;
    };

    document.querySelectorAll('.donation-shield__btn').forEach((bouton) => {
        bouton.addEventListener('click', (evenement) => {
            evenement.preventDefault();
            formulaireActif = bouton.closest('form');

            const carte = bouton.closest('.donation-shield');

            if (carte === null) {
                return;
            }

            offre.textContent = carte.dataset.offerName
                || (carte.querySelector('.donation-shield__desc')?.textContent.trim() ?? '');
            duree.textContent = carte.querySelector('.donation-shield__duration')?.textContent ?? '';
            montant.textContent = carte.querySelector('.donation-shield__price')?.textContent ?? '';

            const aDesMoyens = moyens.querySelectorAll('input[name="method"]').length > 0;
            moyens.hidden = !aDesMoyens;
            aucunMoyen.hidden = aDesMoyens;
            confirmer.disabled = !aDesMoyens;

            modale.showModal();
        });
    });

    fermer?.addEventListener('click', fermerModale);

    // Clic sur le fond : sort de la fenêtre.
    modale.addEventListener('click', (evenement) => {
        if (evenement.target === modale) {
            fermerModale();
        }
    });

    confirmer?.addEventListener('click', () => {
        if (formulaireActif === null) {
            return;
        }

        const choisi = moyens.querySelector('input[name="method"]:checked');

        if (choisi === null) {
            return;
        }

        let champ = formulaireActif.querySelector('input[name="method"]');

        if (champ === null) {
            champ = document.createElement('input');
            champ.type = 'hidden';
            champ.name = 'method';
            formulaireActif.appendChild(champ);
        }

        champ.value = choisi.value;
        const formulaire = formulaireActif;
        modale.close();
        formulaire.submit();
    });
}
