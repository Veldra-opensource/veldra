<?php

declare(strict_types=1);

/**
 * Personnalisation d'une team par son responsable.
 *
 * La couleur se choisit par picker ou code hex ; les animations sont une
 * liste blanche définie par le serveur (TeamService::ANIMATIONS). Chaque
 * option montre son effet en direct sur un marqueur miniature — aucun style
 * arbitraire ne transite (SECURITY.md).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $team
 * @var array<string, string> $animations
 * @var string $csrfToken
 * @var array<string, mixed> $old
 */

$view->extend('layouts.app');
$view->start('content');

$slug = (string) $team['slug'];
$name = isset($old['name']) ? (string) $old['name'] : (string) $team['name'];
$description = isset($old['description'])
    ? (string) $old['description']
    : ($team['description'] !== null ? (string) $team['description'] : '');
$color = isset($old['color'])
    ? (string) $old['color']
    : ($team['color'] !== null ? (string) $team['color'] : '');
$animation = isset($old['animation'])
    ? (string) $old['animation']
    : ($team['animation'] !== null ? (string) $team['animation'] : 'none');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Personnaliser la team</h1>
        <p class="page__subtitle">Le nom, la couleur et l'animation qui identifient votre team.</p>
    </div>
</header>

<form class="form form--narrow" method="post" action="/teams/<?= e($slug) ?>/modifier" novalidate>
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <?= $view->include('components.field', [
        'name' => 'name',
        'label' => 'Nom de l\'team',
        'required' => true,
        'value' => $name,
        'attributes' => ['maxlength' => 64, 'autocomplete' => 'off'],
    ]) ?>

    <?= $view->include('components.field', [
        'name' => 'description',
        'label' => 'Description',
        'type' => 'textarea',
        'rows' => 5,
        'value' => $description,
        'attributes' => ['maxlength' => 2000],
        'hint' => 'Décrivez le thème de l\'team : publié publiquement.',
    ]) ?>

    <div class="field">
        <span class="field__label" id="champ-couleur-identite">Couleur de l\'team</span>

        <div class="color-sync" data-color-sync role="group" aria-labelledby="champ-couleur-identite">
            <input
                type="color"
                class="color-sync__picker"
                data-color-picker
                value="<?= e($color !== '' ? $color : '#4f7cff') ?>"
                aria-label="Choisir la couleur de l\'team"
            >

            <input
                type="text"
                class="field__input color-sync__hex"
                name="color"
                data-color-hex
                value="<?= e($color) ?>"
                maxlength="7"
                pattern="^#[0-9a-fA-F]{6}$"
                placeholder="#4f7cff"
                autocomplete="off"
            >

            <span class="team__mark team__mark--lg color-sync__preview" data-color-preview data-badge-color="<?= e($color !== '' ? $color : '#4f7cff') ?>" aria-hidden="true"></span>
        </div>

        <p class="field__hint" id="champ-couleur-aide">Choisissez dans la roue ou saisissez un code hexadécimal (#4f7cff).</p>
    </div>

    <div class="field">
        <span class="field__label">Animation du marqueur</span>

        <div class="anim-grid" role="radiogroup" aria-label="Animation du marqueur">
            <?php foreach ($animations as $key => $label) : ?>
                <label class="anim-card<?= $animation === $key ? ' anim-card--active' : '' ?>">
                    <input
                        type="radio"
                        name="animation"
                        value="<?= e($key) ?>"
                        <?= $animation === $key ? 'checked' : '' ?>
                        class="anim-card__input"
                    >
                    <span class="anim-card__mark anim-card__mark--<?= e($key) ?>" data-badge-color="<?= e($color !== '' ? $color : '#4f7cff') ?>" aria-hidden="true"></span>
                    <span class="anim-card__label"><?= e($label) ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <p class="field__hint">Un effet léger sur le marqueur de la team. Se désactive si l'animation est réduite.</p>
    </div>

    <div class="form__actions">
        <a class="button button--ghost" href="/teams/<?= e($slug) ?>">Annuler</a>
        <button class="button button--primary" type="submit">Enregistrer</button>
    </div>
</form>
<?php $view->stop(); ?>
