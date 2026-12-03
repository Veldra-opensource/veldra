/**
 * Wiki : copie des scripts, onglets et filtre du sommaire.
 *
 * Deux gestes, tous deux facultatifs : sans JavaScript, les blocs de code
 * restent lisibles et sélectionnables, et les panneaux masqués s'ouvrent par
 * leur ancre. La page reste utilisable, elle est seulement moins confortable.
 */

/** Délai avant que le bouton de copie retrouve son libellé, en millisecondes. */
const RETOUR_LIBELLE = 2000;

/**
 * Copie un texte, avec repli sur les navigateurs sans presse-papiers moderne.
 *
 * `navigator.clipboard` n'existe qu'en contexte sécurisé : sur une instance
 * servie en HTTP, il est absent. Le repli par sélection couvre ce cas plutôt
 * que de laisser le bouton sans effet.
 *
 * @param {string} texte
 * @returns {Promise<boolean>}
 */
async function copier(texte) {
    if (navigator.clipboard !== undefined && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(texte);

            return true;
        } catch {
            // On tombe volontairement sur le repli ci-dessous.
        }
    }

    const zone = document.createElement('textarea');
    zone.value = texte;
    zone.setAttribute('readonly', '');
    zone.style.position = 'fixed';
    zone.style.opacity = '0';
    document.body.append(zone);
    zone.select();

    let ok = false;

    try {
        ok = document.execCommand('copy');
    } catch {
        ok = false;
    }

    zone.remove();

    return ok;
}

function initCopie() {
    document.querySelectorAll('[data-copy-block]').forEach((bloc) => {
        const bouton = bloc.querySelector('[data-copy]');
        const source = bloc.querySelector('[data-copy-source]');

        if (bouton === null || source === null) {
            return;
        }

        const etiquette = bouton.querySelector('.wiki-code__copy-text');
        const initial = etiquette?.textContent ?? 'Copier';
        let attente;

        bouton.addEventListener('click', async () => {
            const reussi = await copier(source.textContent ?? '');

            if (etiquette !== null) {
                etiquette.textContent = reussi
                    ? (bouton.dataset.copiedLabel ?? 'Copié')
                    : 'Échec';
            }

            bouton.classList.toggle('wiki-code__copy--done', reussi);

            window.clearTimeout(attente);
            attente = window.setTimeout(() => {
                if (etiquette !== null) {
                    etiquette.textContent = initial;
                }

                bouton.classList.remove('wiki-code__copy--done');
            }, RETOUR_LIBELLE);
        });
    });
}

function initOnglets() {
    const onglets = [...document.querySelectorAll('[data-tab]')];

    if (onglets.length === 0) {
        return;
    }

    const panneaux = [...document.querySelectorAll('[data-panel]')];

    const afficher = (id) => {
        onglets.forEach((onglet) => {
            const actif = onglet.dataset.tab === id;
            onglet.classList.toggle('wiki-picker__item--active', actif);
            onglet.setAttribute('aria-selected', actif ? 'true' : 'false');
        });

        panneaux.forEach((panneau) => {
            panneau.toggleAttribute('hidden', panneau.dataset.panel !== id);
        });
    };

    onglets.forEach((onglet) => {
        onglet.addEventListener('click', () => {
            afficher(onglet.dataset.tab);

            // L'ancre suit l'onglet : copier l'adresse partage le bon onglet.
            const ancre = onglet.getAttribute('aria-controls');

            if (ancre !== null) {
                history.replaceState(null, '', `#${ancre}`);
            }
        });
    });

    // Une adresse qui vise un panneau (#projet-mobile) l'ouvre à l'arrivée.
    const cible = onglets.find(
        (onglet) => `#${onglet.getAttribute('aria-controls')}` === window.location.hash,
    );

    if (cible !== undefined) {
        afficher(cible.dataset.tab);
    }

    // Les flèches parcourent les onglets, comme l'attend un `role="tablist"`.
    onglets.forEach((onglet, index) => {
        onglet.addEventListener('keydown', (evenement) => {
            const pas = { ArrowRight: 1, ArrowLeft: -1 }[evenement.key];

            if (pas === undefined) {
                return;
            }

            evenement.preventDefault();

            const voisin = onglets[(index + pas + onglets.length) % onglets.length];
            voisin.focus();
            afficher(voisin.dataset.tab);
        });
    });
}

/**
 * Filtre du sommaire.
 *
 * Le wiki tient sur une poignée de sections : un filtre sur les titres et les
 * résumés suffit, et il répond instantanément. Une recherche plein texte
 * exigerait un index côté serveur pour un gain nul à cette échelle.
 *
 * Sans JavaScript, le champ ne fait rien et le sommaire reste entier — donc
 * utilisable.
 */
function initRecherche() {
    const champ = document.querySelector('[data-wiki-search]');

    if (champ === null) {
        return;
    }

    const entrees = [...document.querySelectorAll('[data-wiki-entry]')];
    const vide = document.querySelector('[data-wiki-search-empty]');

    /**
     * Retire les accents : « vie privée » doit répondre à « privee ».
     *
     * @param {string} texte
     * @returns {string}
     */
    const normaliser = (texte) => texte
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase()
        .trim();

    champ.addEventListener('input', () => {
        const terme = normaliser(champ.value);
        let visibles = 0;

        entrees.forEach((entree) => {
            const correspond = terme === ''
                || normaliser(entree.dataset.wikiEntry ?? '').includes(terme);

            entree.toggleAttribute('hidden', !correspond);

            if (correspond) {
                visibles += 1;
            }
        });

        vide?.toggleAttribute('hidden', visibles > 0);
    });
}

initCopie();
initOnglets();
initRecherche();
