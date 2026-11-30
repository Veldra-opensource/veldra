/**
 * Notifications.
 *
 * Le panneau est ouvert par le mécanisme de menu déroulant partagé ; ce module
 * portera la récupération des notifications et les toasts quand le module
 * serveur existera.
 */

/**
 * Affiche un message éphémère.
 *
 * @param {string} message
 * @param {'success'|'info'|'warning'|'danger'} tone
 */
export function toast(message, tone = 'info') {
    const element = document.createElement('div');
    element.className = `alert alert--${tone}`;
    element.setAttribute('role', 'status');
    element.textContent = message;

    const host = document.querySelector('.page');
    host?.prepend(element);

    window.setTimeout(() => element.remove(), 5000);
}

/**
 * Bouton « marquer comme lu » du panneau de la cloche.
 *
 * Un envoi de formulaire rechargerait la page et refermerait le panneau : on
 * marque donc en arrière-plan, puis on met à jour l'entrée et le compteur sur
 * place. La page des notifications, elle, garde son formulaire — elle se
 * recharge de toute façon, et le site doit rester utilisable sans JavaScript.
 */
function jeton() {
    return document.querySelector('meta[name="csrf-token"]')?.content
        ?? document.querySelector('input[name="_token"]')?.value
        ?? '';
}

/**
 * Reflète le nombre de non-lues sur la pastille de la cloche.
 *
 * @param {number} restantes
 */
function actualiserCompteur(restantes) {
    const pastille = document.querySelector('.bell__count');

    if (restantes > 0) {
        if (pastille !== null) {
            pastille.textContent = String(restantes);
        }

        return;
    }

    pastille?.remove();
}

export function initNotificationMarks() {
    const panneau = document.querySelector('[data-dropdown-panel]');

    if (panneau === null) {
        return;
    }

    panneau.addEventListener('click', async (evenement) => {
        const bouton = evenement.target.closest('[data-mark-read]');

        if (bouton === null) {
            return;
        }

        // Le bouton est posé sur l'entrée, qui est un lien : sans cela, le clic
        // suivrait la notification au lieu de la marquer.
        evenement.preventDefault();
        evenement.stopPropagation();

        bouton.disabled = true;

        try {
            const reponse = await fetch(bouton.dataset.markRead, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': jeton(),
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
                credentials: 'same-origin',
            });

            if (!reponse.ok) {
                throw new Error('Requête refusée');
            }

            const donnees = await reponse.json();

            bouton.closest('.dropdown__row')
                ?.querySelector('.dropdown__item')
                ?.classList.add('dropdown__item--read');
            bouton.remove();
            actualiserCompteur(Number(donnees.unread ?? 0));
        } catch {
            bouton.disabled = false;
            toast('La notification n’a pas pu être marquée comme lue.', 'danger');
        }
    });
}
