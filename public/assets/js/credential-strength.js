/**
 * Contrôle de force du mot de passe et du code secret, pendant la saisie.
 *
 * Les règles appliquées ici sont exactement celles du serveur
 * (`app/Validators/CredentialStrength.php`). Elles n'y sont pas *déplacées* :
 * la validation reste faite côté serveur, seule à faire autorité — ce fichier
 * est modifiable par quiconque ouvre les outils de développement.
 *
 * Ce qu'il apporte est ailleurs. Un formulaire d'inscription refusé une fois
 * revient vide, secrets compris : la personne retape tout pour découvrir un
 * second reproche, puis un troisième. Afficher les exigences pendant la frappe
 * évite l'aller-retour, et affiche du même coup ce qui est attendu — ce que
 * l'aide sous le champ ne disait qu'à moitié.
 */

/** Aligné sur CredentialStrength::PASSWORD_MIN. */
export const MOT_DE_PASSE_MIN = 12;

/** Aligné sur CredentialStrength::SECRET_CODE_DIGITS. */
export const CODE_CHIFFRES = 8;

/** Aligné sur la liste COURANTS du validateur. */
const COURANTS = [
    'motdepasse', 'password', 'azertyuiop', 'qwertyuiop', 'administrateur',
    'jenesaispas', 'changemedemande', 'iloveyou', 'bonjourbonjour',
    'password1234', 'motdepasse123', 'azerty123456', 'qwerty123456',
    '123456789012', 'abcdefghijkl', 'lemotdepasse',
];

function distincts(valeur) {
    return new Set([...valeur]).size;
}

function formeUneSuite(chiffres) {
    let croissante = true;
    let decroissante = true;

    for (let i = 1; i < chiffres.length; i += 1) {
        const ecart = Number(chiffres[i]) - Number(chiffres[i - 1]);
        croissante = croissante && ecart === 1;
        decroissante = decroissante && ecart === -1;
    }

    return croissante || decroissante;
}

/**
 * Critères du mot de passe.
 *
 * Le pseudo est lu à chaque appel plutôt que capturé : il se saisit dans le
 * même formulaire, souvent après le mot de passe.
 */
export function criteresMotDePasse(valeur, pseudo) {
    const reduit = valeur.toLowerCase();

    return [
        { texte: `Au moins ${MOT_DE_PASSE_MIN} caractères`, rempli: valeur.length >= MOT_DE_PASSE_MIN },
        { texte: 'Au moins 5 caractères différents', rempli: distincts(valeur) >= 5 },
        {
            texte: 'Ne contient pas votre pseudo',
            rempli: pseudo.length < 3 || !reduit.includes(pseudo.toLowerCase()),
        },
        { texte: 'N’est pas un mot de passe courant', rempli: !COURANTS.includes(reduit) },
    ];
}

export function criteresCodeSecret(valeur) {
    const chiffres = valeur.replace(/\D/gu, '');
    const complet = chiffres.length === CODE_CHIFFRES;

    return [
        { texte: `Exactement ${CODE_CHIFFRES} chiffres`, rempli: complet },
        { texte: 'Au moins 4 chiffres différents', rempli: complet && distincts(chiffres) >= 4 },
        { texte: 'Ne forme pas une suite', rempli: complet && !formeUneSuite(chiffres) },
        { texte: 'Ne répète pas le même bloc de 4', rempli: complet && !/^(\d{4})\1$/u.test(chiffres) },
    ];
}

function rendre(liste, criteres) {
    criteres.forEach((critere, index) => {
        const element = liste.children[index];

        element.className = 'strength__item' + (critere.rempli ? ' strength__item--ok' : '');
        // L'état est lisible autrement que par la couleur : une coche seule
        // exclurait qui ne distingue pas le vert du gris.
        element.firstElementChild.textContent = critere.rempli ? '✓' : '•';
        element.lastElementChild.textContent = critere.texte;
    });
}

function construire(champ, criteres) {
    const liste = document.createElement('ul');
    liste.className = 'strength';

    criteres.forEach(() => {
        const item = document.createElement('li');
        const marque = document.createElement('span');
        marque.className = 'strength__mark';
        marque.setAttribute('aria-hidden', 'true');
        item.append(marque, document.createElement('span'));
        liste.append(item);
    });

    // Après l'aide du champ, pas après le champ : l'ordre de lecture reste
    // « ce qu'on demande », puis « où vous en êtes ».
    champ.closest('.field')?.append(liste);

    return liste;
}

export function initCredentialStrength() {
    const champs = document.querySelectorAll('[data-force]');

    if (champs.length === 0) {
        return;
    }

    const pseudo = document.querySelector('input[name="username"]');

    champs.forEach((champ) => {
        const secret = champ.dataset.force === 'secret';
        const calculer = () => (secret
            ? criteresCodeSecret(champ.value)
            : criteresMotDePasse(champ.value, pseudo?.value ?? ''));

        const liste = construire(champ, calculer());
        const actualiser = () => rendre(liste, calculer());

        actualiser();
        champ.addEventListener('input', actualiser);

        // Le critère « ne contient pas votre pseudo » dépend d'un autre champ :
        // sans cette écoute, il resterait au vert jusqu'à ce qu'on retouche le
        // mot de passe.
        if (!secret && pseudo !== null) {
            pseudo.addEventListener('input', actualiser);
        }
    });
}
