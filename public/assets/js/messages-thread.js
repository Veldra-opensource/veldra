/**
 * Réponse « flottante » dans une conversation privée.
 *
 * Le fil s'affiche du plus récent au plus ancien et la zone de réponse est en
 * haut. « Répondre » ou « Citer » sur un message la déplace juste sous ce
 * message, pour écrire en le gardant sous les yeux ; « Remettre en haut » la
 * replace. Le formulaire est déplacé, pas recréé : brouillon, aperçu et pièces
 * jointes restent intacts. L'insertion de la citation est faite par forum.js.
 */

const INLINE_CLASS = 'pm-reply--inline';

/** Place la zone de réponse sous `target`, ou à son repère d'origine. */
function moveReply(box, home, reset, target) {
    const textarea = box.querySelector('textarea');
    const start = textarea?.selectionStart ?? 0;
    const end = textarea?.selectionEnd ?? 0;

    (target ?? home).after(box);
    box.classList.toggle(INLINE_CLASS, Boolean(target));
    reset.hidden = !target;
    box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });

    if (textarea) {
        // Un élément déplacé perd le focus : on le rend sans perdre le curseur.
        textarea.focus({ preventScroll: true });
        textarea.setSelectionRange(start, end);
    }
}

export function initMessageReplies() {
    const box = document.querySelector('[data-reply-box]');
    const reset = box?.querySelector('[data-reply-reset]');

    if (!box || !reset) {
        return;
    }

    // Repère invisible de la position d'origine, pour pouvoir y revenir.
    const home = document.createComment('reponse');
    box.before(home);

    document.querySelectorAll('[data-reply-here]').forEach((button) => {
        button.addEventListener('click', () => {
            const message = button.closest('.pm');

            if (message) {
                moveReply(box, home, reset, message);
            }
        });
    });

    reset.addEventListener('click', () => moveReply(box, home, reset, null));
}
