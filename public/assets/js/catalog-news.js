/**
 * Repère « nouveau depuis votre dernière visite » du catalogue.
 *
 * La dernière visite est gardée dans le navigateur (localStorage) et nulle
 * part ailleurs : le serveur ne conserve aucune trace de navigation (Zero
 * Log). Le repère est donc propre à chaque appareil.
 *
 * Une « visite » se termine après 30 minutes sans ouvrir le catalogue : tant
 * qu'on y navigue (pages, filtres), la référence ne bouge pas, sinon passer à
 * la page 2 effacerait les badges de la page 1.
 */

const STORAGE_KEY = 'veldra.catalogue.visite';
const SESSION_GAP_SECONDS = 30 * 60;

function readState() {
    try {
        const state = JSON.parse(window.localStorage.getItem(STORAGE_KEY) ?? 'null');

        return state !== null && Number.isFinite(state.seen) ? state : null;
    } catch {
        return null;
    }
}

function writeState(state) {
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
    } catch {
        // Stockage refusé (navigation privée) : pas de repère, rien de cassé.
    }
}

/**
 * Avance l'horloge de visite et renvoie la référence à comparer, ou null à
 * la toute première visite (tout marquer « nouveau » n'aurait aucun sens).
 */
function visitReference(now) {
    const previous = readState();
    let reference = previous?.ref ?? null;

    if (previous === null) {
        reference = null;
    } else if (now - previous.seen > SESSION_GAP_SECONDS) {
        reference = previous.seen;
    }

    writeState({ ref: reference, seen: now });

    return reference;
}

function formatVisit(seconds) {
    return new Date(seconds * 1000).toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    }).replace(':', 'h');
}

export function initCatalogNews() {
    const list = document.querySelector('[data-last-visit]');

    if (list === null) {
        return;
    }

    const reference = visitReference(Math.floor(Date.now() / 1000));

    if (reference === null) {
        return;
    }

    const cards = [...list.querySelectorAll('[data-available-at]')];
    const fresh = cards.filter((card) => Number(card.dataset.availableAt) > reference);

    for (const card of fresh) {
        card.classList.add('torrent--new');
        card.querySelector('[data-new-badge]')?.removeAttribute('hidden');
    }

    const counter = document.querySelector('[data-new-count]');

    if (counter !== null && fresh.length > 0) {
        // Toute la page est neuve et d'autres pages suivent : il y en a
        // sans doute d'autres plus loin.
        const more = fresh.length === cards.length && list.hasAttribute('data-more-pages');
        const total = more ? `${fresh.length}+` : `${fresh.length}`;
        const pluriel = fresh.length > 1 ? 'x' : '';

        counter.textContent = `· ${total} nouveau${pluriel} depuis votre dernière visite (${formatVisit(reference)})`;
        counter.removeAttribute('hidden');
    }

    initMarkSeen(list, fresh, counter);

    // La ligne de reprise n'a de sens que dans l'ordre chronologique de la
    // première page : ailleurs, nouveaux et anciens sont mêlés.
    if (!list.hasAttribute('data-last-visit-mark') || fresh.length === 0) {
        return;
    }

    const firstSeen = cards.find((card) => Number(card.dataset.availableAt) <= reference);

    if (firstSeen === undefined) {
        return;
    }

    const divider = document.createElement('p');
    divider.className = 'catalog-divider';
    divider.setAttribute('role', 'separator');
    divider.textContent = `Déjà en ligne lors de votre dernière visite (${formatVisit(reference)})`;
    firstSeen.before(divider);
}

/**
 * « Tout marquer comme vu » : la visite en cours devient la référence, les
 * repères disparaissent et ne reviennent pas au rechargement.
 */
function initMarkSeen(list, fresh, counter) {
    const button = document.querySelector('[data-mark-seen]');

    if (button === null || fresh.length === 0) {
        return;
    }

    button.removeAttribute('hidden');
    button.addEventListener('click', () => {
        const now = Math.floor(Date.now() / 1000);
        writeState({ ref: now, seen: now });

        for (const card of fresh) {
            card.classList.remove('torrent--new');
            card.querySelector('[data-new-badge]')?.setAttribute('hidden', '');
        }

        list.querySelector('.catalog-divider')?.remove();
        counter?.setAttribute('hidden', '');
        button.setAttribute('hidden', '');
    }, { once: true });
}
