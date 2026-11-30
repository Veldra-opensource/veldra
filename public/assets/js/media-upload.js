/**
 * Dépôt d'avatar et de bannière.
 *
 * Le formulaire fonctionne sans une ligne de JavaScript — le champ natif ouvre
 * le sélecteur, le bouton envoie. Ce module n'ajoute que ce qui manquait pour
 * qu'on sache ce qu'on fait : glisser une image depuis le bureau, lire le nom
 * du fichier retenu, et le voir avant de l'envoyer plutôt que d'avoir à valider
 * pour découvrir le résultat.
 *
 * Le bouton d'envoi part désactivé : il n'y a rien à envoyer tant que rien
 * n'est choisi, et un bouton qui invite à cliquer pour se voir refusé est une
 * fausse promesse.
 */

const INVITE = 'Déposez une image ou cliquez ici';

/** Types acceptés côté serveur ; les rappeler ici évite un aller-retour. */
const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

function estUneImage(fichier) {
    return fichier !== undefined && TYPES.includes(fichier.type);
}

function appliquer(formulaire, fichier) {
    const zone = formulaire.querySelector('[data-media-drop]');
    const nom = formulaire.querySelector('[data-media-name]');
    const apercu = formulaire.querySelector('[data-media-preview]');
    const envoyer = formulaire.querySelector('[data-media-submit]');

    if (!estUneImage(fichier)) {
        zone.classList.remove('media-drop--filled');
        nom.textContent = INVITE;
        envoyer.disabled = true;
        apercu.hidden = true;
        apercu.removeAttribute('src');

        return;
    }

    zone.classList.add('media-drop--filled');
    nom.textContent = fichier.name;
    envoyer.disabled = false;

    // L'URL objet est révoquée au chargement : la garder retiendrait le fichier
    // en mémoire à chaque essai, et on peut en essayer beaucoup.
    const url = URL.createObjectURL(fichier);

    apercu.addEventListener('load', () => URL.revokeObjectURL(url), { once: true });
    apercu.src = url;
    apercu.hidden = false;
}

export function initMediaUploads() {
    document.querySelectorAll('[data-media-form]').forEach((formulaire) => {
        const champ = formulaire.querySelector('[data-media-input]');
        const zone = formulaire.querySelector('[data-media-drop]');

        champ.addEventListener('change', () => appliquer(formulaire, champ.files[0]));

        ['dragenter', 'dragover'].forEach((evenement) => {
            zone.addEventListener(evenement, (e) => {
                e.preventDefault();
                zone.classList.add('media-drop--over');
            });
        });

        ['dragleave', 'drop'].forEach((evenement) => {
            zone.addEventListener(evenement, () => zone.classList.remove('media-drop--over'));
        });

        zone.addEventListener('drop', (e) => {
            e.preventDefault();

            const fichier = e.dataTransfer?.files?.[0];

            if (!estUneImage(fichier)) {
                return;
            }

            // Le champ reçoit le fichier déposé : c'est lui que le formulaire
            // enverra, le glisser-déposer ne fait que le remplir.
            const transfert = new DataTransfer();
            transfert.items.add(fichier);
            champ.files = transfert.files;

            appliquer(formulaire, fichier);
        });

        // Retirer une image ne passe pas par le champ : le bouton porte son
        // propre `formaction` et n'a rien à valider.
        formulaire.querySelectorAll('[formnovalidate]').forEach((bouton) => {
            bouton.addEventListener('click', () => champ.removeAttribute('required'));
        });
    });
}
