<?php

declare(strict_types=1);

/**
 * Choix d'un torrent pour le diagnostic d'essaim.
 *
 * Le champ tape un nom et l'autocomplétion propose les titres du catalogue ;
 * choisir une proposition remplit l'identifiant caché et envoie le formulaire.
 * Sans JavaScript, taper le nom complet suffit — le serveur le résout.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string|null $notice
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Diagnostic d'essaim</h1>
        <p class="page__subtitle">
            Ce que le tracker voit des pairs d'un torrent — rôles, volumes et
            fraîcheur, sans aucune identité.
        </p>
    </div>

    <?php // Diagnostiquer un torrent suppose de savoir lequel est cassé :
          // la vue d'ensemble est le point d'entrée quand on l'ignore. ?>
    <a class="button button--secondary button--small"
       href="/administration/diagnostic/catalogue">
        Voir la santé du catalogue
    </a>
</header>

<section class="card">
    <header class="card__header"><h2 class="card__title">Quel torrent ?</h2></header>

    <form class="diagnostic__form" method="get" action="/administration/diagnostic" role="search">
        <div class="field">
            <label class="sr-only" for="champ-torrent">Nom du torrent</label>
            <input class="field__input" id="champ-torrent" type="text" name="titre"
                   placeholder="Tape le nom du torrent…" maxlength="200" required
                   data-autocomplete
                   data-endpoint="/recherche/torrents"
                   data-label="title"
                   data-meta="id"
                   data-value="id"
                   data-target="#torrent-id"
                   data-submit>
            <input type="hidden" name="id" id="torrent-id" value="">
        </div>
        <button class="button button--primary" type="submit">Diagnostiquer</button>
    </form>

    <?php if ($notice !== null) : ?>
        <div class="alert alert--warning" role="alert"><?= e($notice) ?></div>
    <?php endif; ?>
</section>
<?php $view->stop(); ?>
