/**
 * Infobulle sur les textes coupés.
 *
 * Plusieurs libellés du site sont tronqués par CSS quand la place manque : le
 * nom de qui a publié un torrent, le titre d'un sujet, l'objet d'une
 * conversation. Coupés, ils deviennent illisibles — « professeur — publication
 * individuelle » se réduit à « professeur — publica… », et on ne sait plus qui
 * a publié.
 *
 * L'attribut `title` répond à la question au survol, mais le poser dans les
 * gabarits l'afficherait *toujours*, y compris sur un texte entier : une
 * infobulle qui répète mot pour mot ce qu'on lit déjà est une gêne, pas une
 * aide. Seul le navigateur sait si le texte tient, et seulement une fois la
 * page mise en page — d'où cette vérification ici.
 *
 * L'attribut est retiré dès que le texte redevient entier, par exemple quand la
 * fenêtre s'élargit : une infobulle périmée mentirait moins visiblement qu'elle
 * ne gênerait, mais elle mentirait quand même.
 */

/**
 * Éléments dont le CSS coupe le texte.
 *
 * Liste explicite plutôt que parcours de toutes les règles calculées : la page
 * des torrents porte plusieurs milliers de nœuds, et interroger le style
 * calculé de chacun coûterait plus cher que le service rendu.
 */
const SELECTEURS = [
    '.torrent__name',
    '.team-tag',
    '.feed__text',
    '.results__extract',
    '.ranking-table__name',
    '.torrent-preview__title',
    '.forum-row__last-title',
    '.topic-row__title',
    '.topic-row__last-author',
    '.conversation-row__subject',
    '.conversation-row__preview',
    '.conversation-row__members',
].join(',');

/**
 * Éléments dont le texte est réparti sur plusieurs enfants.
 *
 * Le tag d'un publieur affiche « compte-supprime » et « publication
 * individuelle » dans deux `span` distincts, parce que le CSS les rétrécit
 * différemment. Poser l'infobulle sur celui des deux qui déborde donnerait un
 * résultat déroutant : survoler le pseudo n'afficherait rien, et la bulle du
 * suffixe ne rappellerait pas de qui il s'agit. La question « à qui est cette
 * publication ? » se pose sur l'ensemble, la réponse doit donc porter sur
 * l'ensemble, dès qu'une seule de ses parties est coupée.
 */
const COMPOSITES = '.team-tag';

/** Marge d'un pixel : les largeurs fractionnaires arrondissent au hasard. */
const TOLERANCE = 1;

/** Prise en charge d'un élément apparu après le premier passage. */
let surveiller = () => {};

/**
 * Le texte dépasse-t-il la place qui lui est faite ?
 *
 * Comparer les dimensions de défilement à celles affichées suffit pour une
 * coupure à l'ellipse : le contenu déborde, et le navigateur le dit.
 *
 * Une coupure au nombre de lignes (`-webkit-line-clamp`, utilisée sur les noms
 * de torrents) ne se voit pas ainsi : le navigateur supprime les lignes en
 * trop au lieu de les faire déborder, et la hauteur de défilement reste égale
 * à la hauteur affichée. Mesurée de cette façon, une release tronquée à mi-mot
 * passait pour entière — c'est le cas qui n'affichait aucune infobulle.
 *
 * D'où le second passage : la limite est levée le temps d'une mesure, puis
 * remise. Il coûte un recalcul de mise en page, donc il n'a lieu que sur les
 * éléments effectivement limités, et seulement quand la première mesure n'a
 * rien conclu.
 */
function estCoupe(element) {
    if (element.scrollWidth > element.clientWidth + TOLERANCE
        || element.scrollHeight > element.clientHeight + TOLERANCE) {
        return true;
    }

    const limite = getComputedStyle(element).webkitLineClamp;

    if (limite === undefined || limite === '' || limite === 'none') {
        return false;
    }

    const hauteurAffichee = element.clientHeight;
    const clampInitial = element.style.webkitLineClamp;

    // La hauteur minimale réserve deux lignes même à un nom court : sans la
    // neutraliser, un nom d'une seule ligne se mesurerait plus bas que sa
    // hauteur affichée et rien ne changerait — mais un nom de trois lignes
    // aussi, car la réserve masquerait l'écart.
    const minInitial = element.style.minHeight;

    element.style.webkitLineClamp = 'unset';
    element.style.minHeight = '0';

    const hauteurComplete = element.scrollHeight;

    element.style.webkitLineClamp = clampInitial;
    element.style.minHeight = minInitial;

    return hauteurComplete > hauteurAffichee + TOLERANCE;
}

/**
 * Libellé complet d'un élément, séparateurs compris.
 *
 * `textContent` collerait les enfants bout à bout — « compte-supprimepublication
 * individuelle » — car l'espace qui les sépare vient de la mise en page, pas du
 * texte.
 */
function libelle(element) {
    if (!element.matches(COMPOSITES)) {
        return element.textContent.trim().replace(/\s+/gu, ' ');
    }

    return [...element.children]
        .map((enfant) => enfant.textContent.trim())
        .filter((texte) => texte !== '')
        .join(' — ');
}

function coupeQuelquePart(element) {
    if (!element.matches(COMPOSITES)) {
        return estCoupe(element);
    }

    return [...element.children].some((enfant) => estCoupe(enfant));
}

function actualiser(element) {
    // Le texte porté par un élément déjà pourvu d'un `title` écrit à la main
    // ne nous appartient pas : l'écraser remplacerait une explication par une
    // simple répétition.
    if (element.dataset.infobulle === undefined && element.hasAttribute('title')) {
        return;
    }

    if (coupeQuelquePart(element)) {
        element.setAttribute('title', libelle(element));
        element.dataset.infobulle = 'auto';

        return;
    }

    if (element.dataset.infobulle === 'auto') {
        element.removeAttribute('title');
        delete element.dataset.infobulle;
    }
}

function parcourir(racine = document) {
    racine.querySelectorAll(SELECTEURS).forEach(actualiser);
}

export function initTruncationTooltips() {
    if (document.querySelector(SELECTEURS) === null) {
        return;
    }

    parcourir();

    // Les polices arrivent après le premier rendu et changent les largeurs :
    // mesurer avant leur chargement conclurait à tort que tout tient.
    if (document.fonts !== undefined) {
        document.fonts.ready.then(() => parcourir());
    }

    // Un redimensionnement peut couper ou rétablir n'importe quel libellé.
    let attente;

    window.addEventListener('resize', () => {
        window.clearTimeout(attente);
        attente = window.setTimeout(() => parcourir(), 150);
    });

    // La fenêtre n'est pas la seule à changer les largeurs : une carte peut
    // rétrécir parce qu'une voisine s'allonge, ou parce qu'un réglage
    // d'affichage change la densité. Observer les éléments eux-mêmes couvre
    // tous ces cas, pas seulement le redimensionnement de la fenêtre.
    if (typeof ResizeObserver === 'function') {
        const observateur = new ResizeObserver((entrees) => {
            entrees.forEach((entree) => actualiser(entree.target));
        });

        document.querySelectorAll(SELECTEURS).forEach((element) => observateur.observe(element));

        // Les éléments qui arrivent plus tard sont observés à leur tour.
        surveiller = (element) => observateur.observe(element);
    }

    // Les listes qui s'allongent sans rechargement (pagination, filtres) ne
    // repasseraient jamais par ici sans cette observation.
    new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            // Le texte d'un élément peut changer sans que l'élément change :
            // c'est le cas d'un compteur ou d'un libellé réécrit sur place.
            const cible = mutation.target.nodeType === Node.ELEMENT_NODE
                ? mutation.target.closest(SELECTEURS)
                : null;

            if (cible !== null) {
                actualiser(cible);
            }

            mutation.addedNodes.forEach((noeud) => {
                if (noeud.nodeType !== Node.ELEMENT_NODE) {
                    return;
                }

                if (noeud.matches(SELECTEURS)) {
                    actualiser(noeud);
                    surveiller(noeud);
                }

                noeud.querySelectorAll(SELECTEURS).forEach((element) => {
                    actualiser(element);
                    surveiller(element);
                });
            });
        });
    }).observe(document.body, { childList: true, subtree: true, characterData: true });
}
