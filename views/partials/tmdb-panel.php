<?php

declare(strict_types=1);

/**
 * Recherche d'une œuvre (TMDB et autres sources) pour compléter une
 * publication : affiche, description, catégorie et genres s'importent un par
 * un. Le titre affiché n'est jamais touché : c'est celui du .torrent.
 *
 * Le panneau vit hors du formulaire : il ne fait que remplir les champs de
 * celui-ci, et ne soumet rien lui-même.
 *
 * @var string $query Recherche proposée au départ.
 * @var string $kind Type proposé au départ (movie, tv, music, book).
 */

$types = ['movie' => 'Film', 'tv' => 'Série', 'music' => 'Musique', 'book' => 'Livre'];
?>
<section class="card tmdb-panel" data-tmdb-panel>
    <header class="card__header">
        <h2 class="card__title">Retrouver l’œuvre</h2>
        <p class="card__subtitle">
            Cherchez le film ou la série, choisissez la bonne correspondance,
            puis importez ce qui vous manque.
        </p>
    </header>

    <div class="tmdb-panel__search">
        <label class="sr-only" for="tmdb-kind">Type d’œuvre</label>
        <select class="field__input field__input--select tmdb-panel__kind" id="tmdb-kind" data-tmdb-kind>
            <?php foreach ($types as $valeur => $libelle) : ?>
                <option value="<?= e($valeur) ?>" <?= $kind === $valeur ? 'selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="sr-only" for="tmdb-query">Titre à rechercher</label>
        <input class="field__input" id="tmdb-query" type="search" maxlength="255"
               value="<?= e($query) ?>" data-tmdb-query>
        <button class="button button--primary button--small" type="button" data-tmdb-search>
            Rechercher
        </button>
    </div>

    <p class="field__hint" data-tmdb-status>
        Le titre est envoyé à un service externe (TMDB, TVMaze, Open Library,
        iTunes) pour trouver une correspondance. Rien n’est conservé.
    </p>

    <div class="tmdb-panel__chosen" data-tmdb-chosen hidden>
        <p class="tmdb-panel__chosen-title" data-tmdb-chosen-title></p>
        <div class="tmdb-panel__actions">
            <button class="button button--small button--ghost" type="button" data-tmdb-import="images">
                Importer l’affiche et le fond
            </button>
            <button class="button button--small button--ghost" type="button" data-tmdb-import="description">
                Importer la description
            </button>
            <button class="button button--small button--ghost" type="button" data-tmdb-import="classement">
                Appliquer catégorie et genres
            </button>
        </div>
        <p class="field__hint" data-tmdb-feedback></p>
    </div>

    <ul class="suggest__list" data-tmdb-results></ul>
</section>
