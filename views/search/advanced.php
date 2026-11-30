<?php

declare(strict_types=1);

/**
 * Recherche avancée du catalogue : formulaire de filtres et résultats.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $browse
 * @var array<int, array{id: int, name: string, slug: string}> $allTags
 * @var array<string, string|list<string>> $inputs
 * @var array<string, string> $sortOptions
 * @var array<string, string|list<string>> $queryParams
 */

$view->extend('layouts.app');
$view->start('content');

$items = $browse['items'] ?? [];
$categories = $browse['categories'] ?? [];
$page = (int) ($browse['page'] ?? 1);
$pages = (int) ($browse['pages'] ?? 1);
$query = (string) $inputs['q'];
$categorySlug = (string) $inputs['categorie'];
$tagsChoisis = $inputs['tags'] ?? [];
$sort = (string) ($browse['sort'] ?? 'recent');

// Arbre de catégories aplati pour un <select> : les enfants sont indentés,
// la hiérarchie se lit dans l'indentation.
$flatCategories = [];

$flatten = static function (array $nodes, int $depth = 0) use (&$flatten, &$flatCategories): void {
    foreach ($nodes as $node) {
        $flatCategories[] = [
            'slug' => (string) $node['slug'],
            'name' => (string) $node['name'],
            'depth' => $depth,
        ];

        if (($node['children'] ?? []) !== []) {
            $flatten($node['children'], $depth + 1);
        }
    }
};
$flatten($categories);

$paginationQuery = $queryParams;
unset($paginationQuery['page']);
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Recherche avancée</h1>
        <p class="page__subtitle">Affinez le catalogue : taille, dates, seedeurs, uploader, tags.</p>
    </div>
</header>

<?php if (($browse['freeleechActive'] ?? false) === true) : ?>
    <div class="alert alert--freeleech" role="status">
        <?php $raison = (string) ($browse['freeleechReason'] ?? 'Freeleech en cours'); ?>
        <?= e($raison) ?> — aucun ratio ne sera débité pendant cet événement.
    </div>
<?php endif; ?>

<form class="advanced-search" method="get" action="/recherche/avancee" role="search">
    <fieldset class="advanced-search__section">
        <legend class="advanced-search__legend">Texte et catégorie</legend>

        <div class="field">
            <label class="field__label" for="as-q">Recherche</label>
            <input class="field__input" type="search" id="as-q" name="q"
                   value="<?= e($query) ?>" placeholder="Titre ou description…">
        </div>

        <div class="field">
            <label class="field__label" for="as-categorie">Catégorie</label>
            <select class="field__input field__input--select" id="as-categorie" name="categorie">
                <option value="">Toutes les catégories</option>
                <?php foreach ($flatCategories as $categorie) : ?>
                    <option value="<?= e($categorie['slug']) ?>"
                            <?= $categorySlug === $categorie['slug'] ? 'selected' : '' ?>>
                        <?= str_repeat('— ', $categorie['depth']) ?><?= e($categorie['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </fieldset>

    <fieldset class="advanced-search__section">
        <legend class="advanced-search__legend">Taille et seedeurs</legend>

        <div class="field">
            <label class="field__label" for="as-taille-min">Taille min. (Go)</label>
            <input class="field__input" type="number" id="as-taille-min" name="taille_min"
                   min="0" max="1000000" step="0.1" value="<?= e((string) $inputs['taille_min']) ?>"
                   inputmode="decimal">
        </div>

        <div class="field">
            <label class="field__label" for="as-taille-max">Taille max. (Go)</label>
            <input class="field__input" type="number" id="as-taille-max" name="taille_max"
                   min="0" max="1000000" step="0.1" value="<?= e((string) $inputs['taille_max']) ?>"
                   inputmode="decimal">
        </div>

        <div class="field">
            <label class="field__label" for="as-seedeurs">Seeders min.</label>
            <input class="field__input" type="number" id="as-seedeurs" name="seedeurs_min"
                   min="0" max="1000000" step="1" value="<?= e((string) $inputs['seedeurs_min']) ?>"
                   inputmode="numeric">
        </div>
    </fieldset>

    <fieldset class="advanced-search__section">
        <legend class="advanced-search__legend">Date d'ajout</legend>

        <div class="field">
            <label class="field__label" for="as-apres">Ajouté après</label>
            <input class="field__input" type="date" id="as-apres" name="ajoute_apres"
                   value="<?= e((string) $inputs['ajoute_apres']) ?>">
        </div>

        <div class="field">
            <label class="field__label" for="as-avant">Ajouté avant</label>
            <input class="field__input" type="date" id="as-avant" name="ajoute_avant"
                   value="<?= e((string) $inputs['ajoute_avant']) ?>">
        </div>
    </fieldset>

    <fieldset class="advanced-search__section">
        <legend class="advanced-search__legend">Uploader et tags</legend>

        <div class="field">
            <label class="field__label" for="as-uploader">Uploader</label>
            <input class="field__input" type="text" id="as-uploader" name="uploader"
                   value="<?= e((string) $inputs['uploader']) ?>" placeholder="Pseudo, partiel accepté"
                   maxlength="255" autocomplete="off">
        </div>

        <div class="field">
            <label class="field__label" for="as-tags">Tags</label>
            <select class="field__input field__input--select" id="as-tags" name="tags[]" multiple size="6">
                <?php foreach ($allTags as $tag) : ?>
                    <option value="<?= e((string) $tag['slug']) ?>"
                            <?= in_array($tag['slug'], $tagsChoisis, true) ? 'selected' : '' ?>>
                        <?= e((string) $tag['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="field__hint">Maintenez Ctrl (⌘ sur Mac) pour en choisir plusieurs.</span>
        </div>
    </fieldset>

    <fieldset class="advanced-search__section">
        <legend class="advanced-search__legend">Options</legend>

        <label class="toggle">
            <input type="checkbox" name="freeleech" value="1"
                   <?= ($browse['freeleechOnly'] ?? false) ? 'checked' : '' ?>>
            <span class="toggle__track" aria-hidden="true"></span>
            <span class="toggle__label">Freeleech</span>
        </label>

        <label class="toggle">
            <input type="checkbox" name="exclusif" value="1"
                   <?= ($browse['exclusiveOnly'] ?? false) ? 'checked' : '' ?>>
            <span class="toggle__track" aria-hidden="true"></span>
            <span class="toggle__label">Exclusivités</span>
        </label>

        <div class="field">
            <label class="field__label" for="as-tri">Trier par</label>
            <select class="field__input field__input--select" id="as-tri" name="tri">
                <?php foreach ($sortOptions as $value => $label) : ?>
                    <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </fieldset>

    <div class="advanced-search__actions">
        <button class="button button--primary" type="submit">Rechercher</button>
        <a class="button button--ghost" href="/recherche/avancee">Réinitialiser</a>
    </div>
</form>

<div class="catalog-bar">
    <p class="catalog-bar__count">
        <?= e($browse['total'] ?? 0) ?> torrent<?= (int) ($browse['total'] ?? 0) > 1 ? 's' : '' ?>
    </p>
</div>

<?php if ($items === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'torrent',
        'title' => 'Aucun torrent trouvé',
        'text' => 'Élargissez vos critères : la recherche porte sur le titre, la description, la taille, les dates, les seedeurs, l\'uploader et les tags.',
    ]) ?>
<?php else : ?>
    <div class="torrents torrents--cartes" data-hover-preview>
        <?php foreach ($items as $torrent) : ?>
            <?= $view->include('partials.torrent-item', ['torrent' => $torrent, 'mode' => 'cartes']) ?>
        <?php endforeach; ?>
    </div>

    <div class="torrent-preview" data-preview hidden aria-hidden="true">
        <img class="torrent-preview__image" src="" alt="" data-preview-image>
        <p class="torrent-preview__title" data-preview-title></p>
    </div>

    <?= $view->include('components.pagination', [
        'url' => '/recherche/avancee',
        'query' => $paginationQuery,
        'page' => $page,
        'pages' => $pages,
    ]) ?>
<?php endif; ?>
<?php $view->stop(); ?>
