<?php

declare(strict_types=1);

/**
 * Nouvelle demande de contenu.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array{id: int, name: string}> $categories
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Nouvelle demande</h1>
        <p class="page__subtitle">Réclamez un titre absent du catalogue.</p>
    </div>
</header>

<form method="post" action="/demandes">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <div class="form">
        <?= $view->include('components.field', [
            'name' => 'title',
            'label' => 'Titre',
            'type' => 'text',
            'hint' => 'Le titre exact du film, de la série, de l\'album ou du logiciel recherché.',
            'required' => true,
            'autofocus' => true,
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'year',
            'label' => 'Année de sortie',
            'type' => 'number',
            'hint' => 'Pour distinguer les homonymes (ex. 2024). Facultatif.',
            'attributes' => ['min' => '1888', 'max' => '2100'],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'reference_url',
            'label' => 'Lien de référence',
            'type' => 'url',
            'hint' => 'Lien IMDB, TMDB, AlloCiné… pour identifier précisément le contenu. Facultatif.',
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'description',
            'label' => 'Description',
            'type' => 'textarea',
            'rows' => 5,
            'hint' => 'Précisions utiles : année, version, langue, qualité souhaitée… (facultatif)',
        ]) ?>

        <div class="field">
            <label class="field__label" for="champ-category_id">Catégorie</label>
            <select class="field__input" id="champ-category_id" name="category_id">
                <option value="">— Aucune préférence —</option>
                <?php foreach ($categories as $category) : ?>
                    <option value="<?= e((string) $category['id']) ?>"><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="field__hint">La catégorie où le contenu devrait être publié. (facultatif)</p>
        </div>

        <div class="form-actions">
            <a class="button button--ghost" href="/demandes">Annuler</a>
            <button class="button button--primary" type="submit">Publier la demande</button>
        </div>
    </div>
</form>
<?php $view->stop(); ?>
