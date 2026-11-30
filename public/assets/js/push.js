/**
 * Gestion de l'abonnement Web Push côté navigateur.
 *
 * Demande la permission, s'inscrit auprès du service worker, puis envoie
 * l'abonnement au serveur. Au clic sur le bouton de désabonnement, supprime
 * l'enregistrement serveur et désinscrit le service worker push.
 */
(function () {
    'use strict';

    const subscribeBtn = document.querySelector('[data-push-subscribe]');
    const unsubscribeBtn = document.querySelector('[data-push-unsubscribe]');

    if (!subscribeBtn && !unsubscribeBtn) return;

    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        if (subscribeBtn) subscribeBtn.hidden = true;
        if (unsubscribeBtn) unsubscribeBtn.hidden = true;
        return;
    }

    // Au chargement : détecter si un abonnement existe déjà pour afficher
    // le bon bouton.
    checkSubscriptionState();

    if (subscribeBtn) {
        subscribeBtn.addEventListener('click', subscribe);
    }

    if (unsubscribeBtn) {
        unsubscribeBtn.addEventListener('click', unsubscribe);
    }

    async function checkSubscriptionState() {
        try {
            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.getSubscription();

            if (sub) {
                if (subscribeBtn) subscribeBtn.hidden = true;
                if (unsubscribeBtn) unsubscribeBtn.hidden = false;
            } else {
                if (subscribeBtn) subscribeBtn.hidden = false;
                if (unsubscribeBtn) unsubscribeBtn.hidden = true;
            }
        } catch (e) {
            // Service worker pas encore prêt : on laisse les boutons par défaut.
        }
    }

    async function subscribe() {
        if (!subscribeBtn) return;
        let unconfirmedSubscription = null;

        try {
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                return;
            }

            subscribeBtn.disabled = true;
            subscribeBtn.textContent = 'Inscription…';

            const reg = await navigator.serviceWorker.register('/sw.js');
            await navigator.serviceWorker.ready;

            let sub = await reg.pushManager.getSubscription();

            if (!sub) {
                const publicKey = await fetchPublicKey();

                if (!publicKey) {
                    subscribeBtn.textContent = 'Push non configuré';
                    return;
                }

                sub = await reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(publicKey),
                });
            }

            unconfirmedSubscription = sub;
            const response = await fetch('/push/abonnement', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken(),
                },
                body: JSON.stringify(sub),
            });
            if (!response.ok) throw new Error('Abonnement refusé');
            unconfirmedSubscription = null;

            subscribeBtn.hidden = true;
            subscribeBtn.disabled = false;
            subscribeBtn.textContent = 'Activer sur cet appareil';

            if (unsubscribeBtn) {
                unsubscribeBtn.hidden = false;
            }
        } catch (err) {
            if (unconfirmedSubscription) {
                await unconfirmedSubscription.unsubscribe().catch(() => {});
            }
            subscribeBtn.textContent = 'Activer les notifications';
        } finally {
            subscribeBtn.disabled = false;
        }
    }

    async function unsubscribe() {
        if (!unsubscribeBtn) return;

        try {
            unsubscribeBtn.disabled = true;
            unsubscribeBtn.textContent = 'Désinscription…';

            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.getSubscription();

            if (sub) {
                const response = await fetch('/push/desabonnement', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken(),
                    },
                    body: JSON.stringify({ endpoint: sub.endpoint }),
                });
                if (!response.ok) throw new Error('Désabonnement refusé');

                await sub.unsubscribe();
            }

            unsubscribeBtn.hidden = true;
            unsubscribeBtn.disabled = false;
            unsubscribeBtn.textContent = 'Désactiver sur cet appareil';

            if (subscribeBtn) {
                subscribeBtn.hidden = false;
            }
        } catch (err) {
            unsubscribeBtn.disabled = false;
            unsubscribeBtn.textContent = 'Désactiver les notifications';
        }
    }

    async function fetchPublicKey() {
        const res = await fetch('/push/cle');
        const data = await res.json();
        return data.publicKey || '';
    }

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const raw = atob(base64);
        const output = new Uint8Array(raw.length);

        for (let i = 0; i < raw.length; ++i) {
            output[i] = raw.charCodeAt(i);
        }

        return output;
    }
})();
