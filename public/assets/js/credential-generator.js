/**
 * Génération des secrets, et sauvegarde en fichier texte.
 *
 * Deux services rendus à qui s'inscrit sur un site sans adresse email :
 * proposer des secrets solides plutôt que de laisser inventer un douzième
 * mot de passe, et permettre de les mettre de côté avant de valider — car
 * après validation, plus rien n'est réaffichable.
 *
 * Tout se passe dans le navigateur. Les secrets sont tirés de
 * `crypto.getRandomValues`, jamais de `Math.random` qui n'est pas conçu pour
 * ça, et le fichier est assemblé localement : le serveur ne voit ni la
 * génération ni le fichier, et n'a donc rien à consigner (SECURITY.md).
 *
 * Le fichier reste un compromis assumé : un texte en clair sur un disque vaut
 * ce que vaut ce disque. Il vaut tout de même mieux qu'un secret oublié sur un
 * site qui n'a aucun moyen de vous le renvoyer — d'où l'avertissement en tête
 * du fichier, et la préférence pour le gestionnaire de mots de passe rappelée
 * sous le bouton.
 */

import { CODE_CHIFFRES, criteresCodeSecret, criteresMotDePasse } from './credential-strength.js';

/**
 * Alphabet du mot de passe généré.
 *
 * Sans `0`, `O`, `l`, `1` ni `I` : ces caractères se confondent selon la
 * police, et un mot de passe recopié à la main depuis un fichier doit pouvoir
 * l'être sans hésitation.
 */
const ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** Longueur du mot de passe généré, bien au-delà du minimum exigé. */
const LONGUEUR = 20;

/** Taille des groupes séparés par un tiret, pour la lisibilité. */
const GROUPE = 5;

/**
 * Entier aléatoire uniforme dans [0, borne[.
 *
 * Le reste d'une division (`% borne`) favoriserait les premières valeurs
 * quand la borne ne divise pas 2^32 : les tirages en excès sont donc rejetés
 * plutôt que repliés.
 */
function entier(borne) {
    const plafond = Math.floor(0xffffffff / borne) * borne;
    const tampon = new Uint32Array(1);

    let tirage;

    do {
        crypto.getRandomValues(tampon);
        tirage = tampon[0];
    } while (tirage >= plafond);

    return tirage % borne;
}

function motDePasse() {
    let sortie = '';

    for (let i = 0; i < LONGUEUR; i += 1) {
        if (i > 0 && i % GROUPE === 0) {
            sortie += '-';
        }

        sortie += ALPHABET[entier(ALPHABET.length)];
    }

    return sortie;
}

/**
 * Code secret généré, conforme aux règles du serveur.
 *
 * Tiré puis vérifié plutôt que construit pour satisfaire les règles : écarter
 * les suites et les blocs répétés à la construction biaiserait le tirage, et
 * ces motifs sont assez rares pour que quelques essais suffisent.
 */
function codeSecret() {
    for (let essai = 0; essai < 100; essai += 1) {
        let chiffres = '';

        for (let i = 0; i < CODE_CHIFFRES; i += 1) {
            chiffres += String(entier(10));
        }

        if (criteresCodeSecret(chiffres).every((critere) => critere.rempli)) {
            return chiffres;
        }
    }

    return '';
}

/**
 * Remplit un champ et sa confirmation.
 *
 * L'événement est émis explicitement : une valeur posée par script ne déclenche
 * rien, et la liste des critères resterait au gris devant un secret pourtant
 * conforme.
 */
function remplir(champ, valeur) {
    const confirmation = champ.form?.elements[`${champ.name}_confirmation`] ?? null;

    [champ, confirmation].forEach((cible) => {
        if (cible === null) {
            return;
        }

        cible.value = valeur;
        cible.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

/**
 * Rend les secrets lisibles le temps de les recopier.
 *
 * Un secret généré qu'on ne voit pas ne sert à rien : on ne peut ni le
 * vérifier, ni le noter. Le masquage reprend ses droits dès qu'on retape.
 */
function devoiler(champ) {
    const confirmation = champ.form?.elements[`${champ.name}_confirmation`] ?? null;

    [champ, confirmation].forEach((cible) => {
        if (cible !== null) {
            cible.type = 'text';
        }
    });
}

function bouton(libelle, titre) {
    const element = document.createElement('button');

    // Sans `type`, un bouton dans un formulaire l'envoie : on créerait un
    // compte en voulant générer un mot de passe.
    element.type = 'button';
    element.className = 'button button--ghost button--small credential-tools__action';
    element.textContent = libelle;
    element.title = titre;

    return element;
}

/**
 * Contenu du fichier de sauvegarde.
 *
 * Les codes de récupération n'y figurent pas : ils n'existent pas encore à ce
 * stade, le serveur les génère à la création du compte et les affiche à
 * l'écran suivant. Le fichier le dit, plutôt que de laisser croire qu'il
 * contient tout.
 */
function contenu(pseudo, mdp, code) {
    const date = new Date().toLocaleString('fr-FR');

    return [
        `Identifiants ${document.title.split('—').pop()?.trim() || 'Veldra'}`,
        `Enregistrés le ${date}`,
        '',
        `Pseudo        : ${pseudo}`,
        `Mot de passe  : ${mdp}`,
        `Code secret   : ${code}`,
        '',
        '-----------------------------------------------------------',
        'Ce fichier est en clair. Quiconque a accès à cet ordinateur a',
        'accès à votre compte : rangez-le dans un gestionnaire de mots',
        'de passe, puis supprimez-le.',
        '',
        'Le site ne demande aucune adresse email et ne peut donc rien',
        'vous renvoyer. Les codes de récupération, affichés une seule',
        'fois après la création du compte, ne sont pas dans ce fichier',
        '— conservez-les aussi.',
        '-----------------------------------------------------------',
        '',
    ].join('\n');
}

function telecharger(pseudo, mdp, code) {
    const blob = new Blob([contenu(pseudo, mdp, code)], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const lien = document.createElement('a');

    lien.href = url;
    lien.download = `identifiants-${pseudo || 'compte'}.txt`;
    lien.click();

    // L'URL retient le contenu en mémoire tant qu'elle vit : la révoquer est
    // le seul moyen de ne pas laisser traîner les secrets dans l'onglet. Mais
    // la révoquer dans la foulée du clic court-circuite parfois la lecture du
    // fichier par le navigateur, et le téléchargement échoue sans rien dire :
    // le délai laisse l'enregistrement se faire.
    window.setTimeout(() => URL.revokeObjectURL(url), 30000);
}

/**
 * Barre d'actions attachée sous un champ.
 *
 * Placée avant la liste des critères quand elle existe : l'offre de générer
 * un secret se lit mieux avant la liste de ce qu'on exige, et non après.
 */
function outils(champ) {
    const barre = document.createElement('div');
    barre.className = 'credential-tools';

    const bloc = champ.closest('.field');
    const criteres = bloc?.querySelector('.strength') ?? null;

    if (criteres !== null) {
        criteres.before(barre);
    } else {
        bloc?.append(barre);
    }

    return barre;
}

function installerGeneration(champ) {
    const secret = champ.dataset.force === 'secret';
    const action = bouton(
        secret ? 'Générer un code' : 'Générer un mot de passe',
        'Tiré au hasard par votre navigateur, jamais envoyé au site',
    );

    action.addEventListener('click', () => {
        remplir(champ, secret ? codeSecret() : motDePasse());
        devoiler(champ);
    });

    outils(champ).append(action);
}

function installerExport(formulaire) {
    const pseudo = formulaire.elements.username ?? null;
    const mdp = formulaire.querySelector('[data-force="password"]');
    const code = formulaire.querySelector('[data-force="secret"]');

    if (pseudo === null || mdp === null || code === null) {
        return;
    }

    const zone = document.createElement('div');
    zone.className = 'credential-export';

    const action = bouton('Enregistrer mes identifiants (.txt)', 'Le fichier est créé sur votre poste, rien n’est envoyé');
    action.classList.add('credential-export__action');

    const note = document.createElement('p');
    note.className = 'credential-export__note';

    const message = document.createElement('span');
    message.className = 'credential-export__message';
    message.setAttribute('role', 'status');

    note.textContent = 'Fichier en clair : à ranger dans un gestionnaire de mots de passe, puis à supprimer.';
    zone.append(action, note, message);

    const actualiser = () => {
        // Rien à sauvegarder tant que les trois champs ne sont pas remplis, et
        // un fichier incomplet serait pire qu'aucun fichier.
        const valide = criteresMotDePasse(mdp.value, pseudo.value).every((c) => c.rempli)
            && criteresCodeSecret(code.value).every((c) => c.rempli)
            && pseudo.value.trim() !== '';

        action.disabled = !valide;
    };

    action.addEventListener('click', () => {
        telecharger(pseudo.value.trim(), mdp.value, code.value);
        message.textContent = 'Fichier enregistré. Vérifiez-le avant de créer le compte.';
    });

    [pseudo, mdp, code].forEach((champ) => champ.addEventListener('input', actualiser));
    actualiser();

    // Avant le bouton d'envoi : on sauvegarde, puis on valide.
    formulaire.querySelector('[type="submit"]')?.before(zone);
}

export function initCredentialGenerator() {
    document.querySelectorAll('[data-force]').forEach(installerGeneration);

    const formulaire = document.querySelector('[data-credential-export]');

    if (formulaire !== null) {
        installerExport(formulaire);
    }
}
