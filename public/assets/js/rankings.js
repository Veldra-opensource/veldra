/**
 * Onglets des classements.
 *
 * Un seul classement est visible à la fois : les onglets basculent le panneau
 * actif. Le premier classement (« Meilleur seed ») est affiché par défaut,
 * y compris sans JavaScript — le HTML sert déjà son panneau, ce script se
 * contente de gérer les bascules ultérieures.
 *
 * L'accessibilité suit le pattern ARIA « tabs » : role="tablist" sur la
 * barre, role="tab" sur chaque bouton, role="tabpanel" sur chaque panneau.
 */

export function initRankings() {
    const tabs = document.querySelector('[data-rankings-tabs]');

    if (tabs === null) {
        return;
    }

    const buttons = Array.from(tabs.querySelectorAll('[data-ranking-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-ranking-panel]'));

    if (buttons.length === 0 || panels.length === 0) {
        return;
    }

    const activate = (target) => {
        for (const button of buttons) {
            const isActive = button === target;
            button.setAttribute('aria-selected', isActive ? 'true' : 'false');
            button.tabIndex = isActive ? 0 : -1;
        }

        for (const panel of panels) {
            const isActive = panel.dataset.rankingPanel === target.dataset.rankingTab;
            panel.hidden = !isActive;
        }
    };

    for (const button of buttons) {
        button.addEventListener('click', () => activate(button));
    }

    tabs.addEventListener('keydown', (event) => {
        const current = buttons.findIndex((b) => b.getAttribute('aria-selected') === 'true');

        if (current === -1) {
            return;
        }

        let next = null;

        if (event.key === 'ArrowRight') {
            next = (current + 1) % buttons.length;
        } else if (event.key === 'ArrowLeft') {
            next = (current - 1 + buttons.length) % buttons.length;
        }

        if (next !== null) {
            event.preventDefault();
            buttons[next].focus();
            activate(buttons[next]);
        }
    });

    activate(buttons[0]);
}
