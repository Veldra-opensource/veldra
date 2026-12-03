/**
 * Invitation à installer l'application Android.
 *
 * Proposée une seule fois aux visiteurs sur téléphone ou tablette Android.
 * La réponse est gardée dans le localStorage de ce navigateur et nulle part
 * ailleurs (Zero Log) : « Plus tard » la fait taire un mois, le téléchargement
 * un an.
 */

const STORAGE_KEY = 'veldra.app-invite.until';
const DAY = 24 * 60 * 60 * 1000;
const PAUSE_LATER = 30 * DAY;
const PAUSE_DOWNLOADED = 365 * DAY;

/**
 * Android, mais pas une WebView : une application qui embarquerait le site
 * n'a pas à proposer d'installer une application.
 */
export function isAndroidBrowser(userAgent) {
    return /\bAndroid\b/i.test(userAgent) && !/;\s*wv\)/.test(userAgent);
}

/** Vrai si aucun refus ne court encore à l'instant `now`. */
export function isInvitationDue(storedUntil, now) {
    const until = Number(storedUntil);

    return storedUntil === null || !Number.isFinite(until) || until <= now;
}

function readPause() {
    try {
        return window.localStorage.getItem(STORAGE_KEY);
    } catch {
        // Stockage refusé (navigation privée stricte) : sans mémoire du refus,
        // la fenêtre reviendrait à chaque page. Mieux vaut ne rien proposer.
        return undefined;
    }
}

function rememberPause(duration) {
    try {
        window.localStorage.setItem(STORAGE_KEY, String(Date.now() + duration));
    } catch {
        // Rien à faire : la fenêtre est de toute façon fermée pour cette page.
    }
}

export function initAppInvite() {
    const dialog = document.querySelector('[data-app-invite]');

    if (dialog === null || typeof dialog.showModal !== 'function') {
        return;
    }

    if (!isAndroidBrowser(navigator.userAgent)) {
        return;
    }

    const stored = readPause();

    if (stored === undefined || !isInvitationDue(stored, Date.now())) {
        return;
    }

    let pause = PAUSE_LATER;

    dialog.querySelector('[data-app-invite-download]')?.addEventListener('click', () => {
        pause = PAUSE_DOWNLOADED;
        dialog.close();
    });

    dialog.querySelector('[data-app-invite-later]')?.addEventListener('click', () => {
        dialog.close();
    });

    // Clic sur le fond : même sens que « Plus tard ».
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    // Échap, bouton ou téléchargement : toute fermeture vaut réponse.
    dialog.addEventListener('close', () => rememberPause(pause), { once: true });

    dialog.showModal();
}
