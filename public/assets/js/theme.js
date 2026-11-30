/**
 * Choix du thème.
 *
 * La préférence est conservée dans localStorage — donnée locale au navigateur,
 * jamais transmise au serveur (politique Zero Log). Le menu du compte ouvre au
 * survol un sous-menu qui permet de choisir un fond (clair ou sombre) et des
 * couleurs libres ; le thème personnalisé correspond aux variantes
 * « custom-dark » / « custom-light » de variables.css.
 */

const STORAGE_KEY = 'atlas.theme';
const CUSTOM_A_KEY = 'atlas.theme.custom-a';
const CUSTOM_B_KEY = 'atlas.theme.custom-b';

const THEMES = ['dark', 'ocean', 'aurora', 'ember', 'forest', 'candy', 'sunset', 'light', 'custom-dark', 'custom-light'];
const CUSTOM_ID = { dark: 'custom-dark', light: 'custom-light' };
const LIGHT_BASE = new Set(['light', 'custom-light']);
const HEX = /^#[0-9a-f]{6}$/i;

/** Fond du thème courant (« dark » ou « light »). */
function baseOf(theme) {
    return LIGHT_BASE.has(theme) ? 'light' : 'dark';
}

/** Couleurs personnalisées mémorisées, avec repli sur les valeurs par défaut. */
function loadCustom() {
    const hex = (key, fallback) => {
        const value = localStorage.getItem(key);
        return typeof value === 'string' && HEX.test(value) ? value.toLowerCase() : fallback;
    };

    return { a: hex(CUSTOM_A_KEY, '#4f7cff'), b: hex(CUSTOM_B_KEY, '#00d2b8') };
}

/** Applique les couleurs personnalisées au document. */
function applyCustom(colors) {
    const root = document.documentElement;
    root.style.setProperty('--theme-custom-a', colors.a);
    root.style.setProperty('--theme-custom-b', colors.b);
}

/** Couleurs réellement appliquées au thème courant (résolution CSS incluse). */
function currentColors() {
    const root = getComputedStyle(document.documentElement);

    return {
        a: root.getPropertyValue('--color-primary').trim(),
        b: root.getPropertyValue('--color-accent').trim(),
    };
}

/** Synchronise le sous-menu (mode actif, sélecteurs de couleur). */
function syncThemeUi(theme) {
    const base = baseOf(theme);
    const colors = currentColors();

    document.querySelectorAll('[data-theme-mode]').forEach((button) => {
        const active = button.dataset.themeMode === base;
        button.setAttribute('aria-checked', String(active));
        button.classList.toggle('theme-mode--active', active);
    });

    document.querySelectorAll('[data-theme-color]').forEach((input) => {
        const color = input.dataset.themeColor === 'accent' ? colors.b : colors.a;
        if (HEX.test(color) && input.value !== color) {
            input.value = color;
        }
    });
}

/** Applique un thème au document et synchronise le sous-menu. */
export function applyTheme(theme) {
    const resolved = THEMES.includes(theme) ? theme : 'dark';

    if (resolved.startsWith('custom-')) {
        applyCustom(loadCustom());
    }

    document.documentElement.dataset.theme = resolved;
    syncThemeUi(resolved);
    return resolved;
}

/** Fond rétabli par la réinitialisation. */
const DEFAULT_THEME = 'dark';

/** Lit la préférence stockée, sinon celle du système. */
export function preferredTheme() {
    const stored = localStorage.getItem(STORAGE_KEY);

    if (THEMES.includes(stored)) {
        return stored;
    }

    return window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
}

/** Applique et mémorise un thème prédéfini. */
export function setTheme(theme) {
    localStorage.setItem(STORAGE_KEY, theme);
    return applyTheme(theme);
}

/**
 * Rétablit le thème par défaut : fond sombre, couleurs de base.
 *
 * Le sombre est posé explicitement plutôt que rendu au réglage du système.
 * Réinitialiser depuis une machine réglée en clair renvoyait un site clair,
 * alors que le sombre est l'habit dans lequel ce site est dessiné : les
 * contrastes, les lueurs et les cartes y sont calibrés. Revenir « par défaut »
 * doit ramener là.
 */
export function resetTheme() {
    localStorage.removeItem(CUSTOM_A_KEY);
    localStorage.removeItem(CUSTOM_B_KEY);
    return setTheme(DEFAULT_THEME);
}

/** Change le fond (clair / sombre) du thème personnalisé. */
export function setMode(base) {
    return setTheme(CUSTOM_ID[base] ?? 'custom-dark');
}

/** Applique une couleur libre à l'une des deux cases du thème personnalisé. */
export function setCustomColor(role, color) {
    const value = typeof color === 'string' && HEX.test(color) ? color.toLowerCase() : null;

    if (value === null) {
        return;
    }

    const custom = loadCustom();
    const next = role === 'accent' ? { a: custom.a, b: value } : { a: value, b: custom.b };
    const base = baseOf(document.documentElement.dataset.theme);

    applyCustom(next);
    localStorage.setItem(CUSTOM_A_KEY, next.a);
    localStorage.setItem(CUSTOM_B_KEY, next.b);
    setTheme(CUSTOM_ID[base]);
}

export function initTheme() {
    // Le serveur a déjà posé le thème choisi. On ne le recalcule que lorsqu'il
    // a marqué la page comme « suivre le système » : sinon on écraserait un
    // choix explicite du membre.
    if (document.documentElement.hasAttribute('data-theme-auto')) {
        applyTheme(preferredTheme());
    }

    document.querySelectorAll('[data-theme-mode]').forEach((button) => {
        button.addEventListener('click', () => setMode(button.dataset.themeMode));
    });

    document.querySelectorAll('[data-theme-color]').forEach((input) => {
        input.addEventListener('input', () => setCustomColor(input.dataset.themeColor, input.value));
    });

    document.querySelectorAll('[data-theme-reset]').forEach((button) => {
        button.addEventListener('click', resetTheme);
    });
}
