/**
 * Raccourcis clavier et aide aux raccourcis.
 *
 * Deux mécanismes discrets, tous deux branchés par attribut de données :
 *  - un élément `[data-shortcut]` (ex. un lien « Catalogue (t) ») réagit à la
 *    touche indiquée — en dehors des champs de formulaire ;
 *  - un `<dialog data-quick-help>` s'ouvre par « ? » ou par un bouton
 *    `[data-quick-help]`, et liste les raccourcis de la page.
 *
 * Les champs de saisie sont toujours ignorés : taper « t » dans un champ ne
 * doit jamais envoyer le membre au catalogue.
 */

function isTypingTarget(target) {
    return (
        target instanceof HTMLInputElement ||
        target instanceof HTMLTextAreaElement ||
        target instanceof HTMLSelectElement ||
        target instanceof HTMLElement && target.isContentEditable
    );
}

export function initQuickHelp() {
    const dialog = document.querySelector('[data-quick-help]');

    if (dialog === null || typeof dialog.showModal !== 'function') {
        return;
    }

    const open = () => {
        dialog.showModal();
    };

    document.querySelectorAll('[data-quick-help]').forEach((bouton) => {
        bouton.addEventListener('click', open);
    });

    dialog.querySelectorAll('[data-quick-help-close]').forEach((bouton) => {
        bouton.addEventListener('click', () => dialog.close());
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== '?' || isTypingTarget(event.target)) {
            return;
        }

        event.preventDefault();

        if (dialog.open) {
            dialog.close();
        } else {
            open();
        }
    });
}

export function initShortcutNav() {
    document.querySelectorAll('[data-shortcut]').forEach((element) => {
        const key = String(element.dataset.shortcut ?? '').toLowerCase();

        if (key.length !== 1) {
            return;
        }

        document.addEventListener('keydown', (event) => {
            if (event.key.toLowerCase() !== key || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }

            if (isTypingTarget(event.target)) {
                return;
            }

            event.preventDefault();

            if (element instanceof HTMLAnchorElement) {
                window.location.href = element.href;
            } else {
                element.click();
            }
        });
    });
}
