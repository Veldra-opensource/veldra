<?php

declare(strict_types=1);

/** @var string|null $title */
?>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <?php // En développement : empêcher le navigateur de cacher les modules ES,
          // sinon les corrections JS/CSS ne sont pas prises en compte sans
          // Ctrl+Shift+R. ?>
    <?php if (($_ENV['APP_ENV'] ?? 'production') === 'development') : ?>
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <?php endif; ?>
    <?php // Site privé : aucune page ne doit être indexée ni suivie, et rien
          // ne doit nourrir un aperçu de moteur de recherche ou une miniature. ?>
    <meta name="robots" content="noindex, nofollow, noarchive, noimageindex">
    <?php // Jeton exposé une fois : les bascules du menu de thème s'enregistrent
          // en arrière-plan, sans passer par un formulaire. ?>
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <?php // Signal public « connecté » : Veldra Upload le lit dans son
          // navigateur intégré pour proposer la connexion automatique, sans
          // jamais toucher aux formulaires ni aux cookies. Rien de secret. ?>
    <meta name="veldra-session" content="<?= isset($currentUser) && $currentUser !== null ? 'connecte' : 'invite' ?>">
    <?php $nomDuSite = $siteName ?? 'Veldra'; ?>
    <title><?= e($title === null ? $nomDuSite : $title . ' — ' . $nomDuSite) ?></title>


    <?php // Épinglable sur un écran d'accueil : le site s'ouvre alors dans sa
          // propre fenêtre, sans barre d'adresse. Les icônes sont dessinées
          // d'après la marque de la barre latérale, pas photographiées, pour
          // rester nettes à toutes les tailles. ?>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="192x192" href="/assets/img/icone-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/img/icone-180.png">
    <meta name="theme-color" content="#0e1117">

    <link rel="stylesheet" href="<?= e(versioned_asset('/assets/css/main.css')) ?>">

    <?php // Feuilles de style propres à une page : chaque vue concernée définit
          // sa section « styles » avec son propre cache-buster, sinon le
          // navigateur garderait l'ancienne version en cache. ?>
    <?= $view->section('styles') ?>

    <?php // Rétraction de la barre latérale : script classique (non différé)
          // pour poser l'état mémorisé avant le premier rendu, sans quoi la
          // barre clignoterait entre son état étendu et son état rétracté. ?>
    <?php $sidebarInitVersion = filemtime(__DIR__ . '/../../public/assets/js/sidebar-collapse-init.js'); ?>
    <script src="<?= e(asset('/assets/js/sidebar-collapse-init.js')) ?>?v=<?= (int) $sidebarInitVersion ?>"></script>
</head>
