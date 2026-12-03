<?php

declare(strict_types=1);

/**
 * Invitation à installer l'application Android.
 *
 * Toujours rendue, jamais ouverte par le serveur : c'est app-invite.js qui
 * décide, dans le navigateur, s'il s'agit d'un téléphone Android et si le
 * visiteur ne l'a pas déjà écartée. Le serveur ne lit ni ne garde rien
 * (Zero Log), ce qui laisse aussi la page entière dans les caches.
 *
 * L'APK porte son numéro de version dans son nom : seule la page de la
 * dernière version a une adresse stable.
 */
$depot = 'https://github.com/Veldra-opensource/veldra-mobile';
?>
<dialog class="app-invite" data-app-invite aria-labelledby="app-invite-titre" aria-describedby="app-invite-texte">
    <div class="app-invite__icon" aria-hidden="true">
        <?= $view->include('components.icon', ['name' => 'download', 'class' => 'app-invite__glyph']) ?>
    </div>

    <h2 class="app-invite__title" id="app-invite-titre">Veldra existe en application Android</h2>

    <div class="app-invite__text" id="app-invite-texte">
        <p>
            L'application est <strong>open source</strong> : son code est public,
            vous pouvez le vérifier vous-même sur GitHub. N'hésitez pas à l'installer.
        </p>
        <p>
            Les mises à jour arrivent directement depuis GitHub : l'application
            vous les propose d'elle-même, sans pistage ni publicité.
        </p>
    </div>

    <div class="app-invite__actions">
        <a class="button button--primary button--block"
           href="<?= e($depot . '/releases/latest') ?>"
           target="_blank" rel="noopener noreferrer"
           data-app-invite-download>
            Télécharger l'APK
        </a>
        <a class="button button--ghost button--block"
           href="<?= e($depot) ?>"
           target="_blank" rel="noopener noreferrer">
            Voir le code source
        </a>
        <button class="button button--subtle button--block" type="button" data-app-invite-later>
            Plus tard
        </button>
    </div>

    <p class="app-invite__note">
        Prenez le fichier <code>veldra-X.Y.Z.apk</code> de la dernière version.
        Android 7.0 ou plus récent ; il vous demandera d'autoriser l'installation
        depuis votre navigateur.
    </p>
</dialog>
