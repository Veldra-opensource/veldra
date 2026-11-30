/**
 * Choix du responsable à la création d'une team.
 *
 * Le champ de pseudo n'a de sens que si l'on désigne quelqu'un d'autre : le
 * montrer en permanence laisserait croire qu'il faut le remplir, alors que le
 * cas courant reste « moi-même ».
 *
 * Le serveur décide seul, et refait la vérification : ce module ne fait
 * qu'éviter d'afficher un champ inutile. Sans JavaScript, le champ reste
 * visible et le formulaire fonctionne — c'est le pire cas acceptable, jamais
 * un blocage.
 */
export function initTeamOwner() {
    document.querySelectorAll('[data-team-owner]').forEach((bloc) => {
        const champ = bloc.querySelector('[data-team-owner-field]');
        const saisie = champ?.querySelector('input[type="text"], input:not([type])');

        if (champ === null || saisie === null) {
            return;
        }

        const appliquer = () => {
            const surMesure = bloc.querySelector('[data-team-owner-mode]:checked')?.value === 'member';

            champ.hidden = !surMesure;

            // `required` suit l'affichage : exigé, un champ caché empêche
            // l'envoi du formulaire sans que rien ne montre pourquoi.
            saisie.required = surMesure;

            if (surMesure) {
                saisie.focus();

                return;
            }

            saisie.value = '';
        };

        bloc.querySelectorAll('[data-team-owner-mode]').forEach((bouton) => {
            bouton.addEventListener('change', appliquer);
        });

        appliquer();
    });
}
