<?php

declare(strict_types=1);

/**
 * Réinitialisation du code secret.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $csrfToken
 */

$view->extend('layouts.auth');
$view->start('content');
?>
<section class="auth-card auth-card--wide">
    <h1 class="auth-card__title">Nouveau code secret</h1>
    <p class="auth-card__subtitle">
        Votre mot de passe suffit à prouver que le compte est le vôtre.
    </p>

    <form class="form" method="post" action="/code-secret-oublie" autocomplete="off">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

        <?= $view->include('components.field', [
            'name' => 'username',
            'label' => 'Pseudo',
            'required' => true,
            'autofocus' => true,
            'attributes' => ['maxlength' => 32, 'autocomplete' => 'username'],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'password',
            'label' => 'Mot de passe',
            'type' => 'password',
            'required' => true,
            'attributes' => ['autocomplete' => 'current-password'],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'secret_code',
            'label' => 'Nouveau code secret',
            'type' => 'password',
            'required' => true,
            'hint' => 'Huit chiffres, ni suite ni répétition : il suffit désormais, avec votre pseudo, à reprendre le compte.',
            'attributes' => ['inputmode' => 'numeric', 'maxlength' => 8, 'autocomplete' => 'off'],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'secret_code_confirmation',
            'label' => 'Confirmer le code secret',
            'type' => 'password',
            'required' => true,
            'attributes' => ['inputmode' => 'numeric', 'maxlength' => 8, 'autocomplete' => 'off'],
        ]) ?>

        <div class="form-actions">
            <button class="button button--primary" type="submit">Changer le code secret</button>
        </div>
    </form>

    <div class="auth-card__footer">
        <a href="/compte-inaccessible">Retour</a>
    </div>
</section>
<?php $view->stop(); ?>
