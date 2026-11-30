<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Notifications Web Push (VAPID).
 *
 * `PushService` lisait déjà ces clés, mais aucun fichier ne les fournissait :
 * la configuration renvoyait toujours une valeur vide et le service sortait
 * en silence — le push ne pouvait donc jamais fonctionner, quelles que soient
 * les préférences du membre.
 *
 * La clé privée est un secret : elle vient de `.env`, jamais du code. La clé
 * publique, elle, est distribuée au navigateur et vit dans les réglages du
 * site (`push.vapid_public_key`), avec le reste de ce que l'administration
 * peut changer à chaud.
 *
 * Sans `VAPID_PRIVATE_KEY`, le push reste inactif, sans erreur.
 */
return [
    // `VAPID_PRIVATE_KEY` plutôt qu'un nom neuf : c'est celui que le projet
    // documentait déjà.
    // Clé privée VAPID, en base64url. À générer une fois, puis à conserver :
    // la remplacer invalide toutes les inscriptions existantes.
    'vapid_private_key' => Env::get('VAPID_PRIVATE_KEY', ''),

    // Identité du serveur applicatif, exigée par la spécification VAPID.
    // Une URL https ou un mailto joignable par l'opérateur du service push.
    'vapid_subject' => Env::get('VAPID_SUBJECT', 'mailto:noreply@localhost'),
];
