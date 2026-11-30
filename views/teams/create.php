<?php

declare(strict_types=1);

/**
 * Création d'une team (staff uniquement).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $csrfToken
 * @var array<string, string> $animations
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Créer une team</h1>
        <p class="page__subtitle">Un groupe de membres autour d'un centre d'intérêt partagé.</p>
    </div>
</header>

<form class="form form--narrow" method="post" action="/teams/stocker" novalidate>
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <?php // À qui appartient la team. Le staff crée souvent pour quelqu'un
          // d'autre : sans ce choix, il fallait créer puis transférer, et rien
          // ne permettait de transférer. Le bloc précède le nom parce que la
          // réponse change ce qu'on écrit ensuite. ?>
    <fieldset class="field team-owner" data-team-owner>
        <legend class="field__label">Responsable de la team</legend>

        <div class="team-owner__choices">
            <label class="team-owner__choice">
                <input type="radio" name="owner" value="self" checked data-team-owner-mode>
                <span>Moi-même</span>
            </label>

            <label class="team-owner__choice">
                <input type="radio" name="owner" value="member" data-team-owner-mode>
                <span>Un autre membre</span>
            </label>
        </div>

        <div class="team-owner__field" data-team-owner-field hidden>
            <?= $view->include('components.field', [
                'name' => 'owner_username',
                'label' => 'Pseudo du responsable',
                'hint' => 'Tapez les premières lettres : les pseudos correspondants sont proposés.',
                'attributes' => [
                    'maxlength' => 32,
                    'autocomplete' => 'off',
                    'data-username-suggest' => '',
                ],
            ]) ?>
        </div>
    </fieldset>

    <?= $view->include('components.field', [
        'name' => 'name',
        'label' => 'Nom de l\'team',
        'required' => true,
        'attributes' => ['maxlength' => 64, 'autocomplete' => 'off'],
    ]) ?>

    <?= $view->include('components.field', [
        'name' => 'description',
        'label' => 'Description',
        'type' => 'textarea',
        'rows' => 5,
        'attributes' => ['maxlength' => 1000],
        'hint' => 'Décrivez le thème de l\'team : publié publiquement.',
    ]) ?>

    <?= $view->include('components.color-sync', [
        'name' => 'color',
        'label' => 'Couleur de l\'team',
        'hint' => 'Choisissez dans la roue ou saisissez un code hexadécimal (#4f7cff). Sert à distinguer les teams.',
    ]) ?>

    <fieldset class="field">
        <legend class="field__label">Animation du marqueur</legend>
        <div class="anim-grid">
            <?php foreach ($animations as $key => $label) : ?>
                <label class="anim-card">
                    <input type="radio" name="animation" value="<?= e($key) ?>" <?= $key === 'none' ? 'checked' : '' ?>>
                    <span class="anim-card__mark team__mark team__mark--<?= e($key) ?>">T</span>
                    <span class="anim-card__label"><?= e($label) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="field__hint">Un effet discret sur le marqueur de la team. Modifiable plus tard par le responsable.</p>
    </fieldset>

    <div class="form__actions">
        <a class="button button--ghost" href="/teams">Annuler</a>
        <button class="button button--primary" type="submit">Créer la team</button>
    </div>
</form>
<?php $view->stop(); ?>
