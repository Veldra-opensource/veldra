<?php

declare(strict_types=1);

/**
 * Re-vérification du code secret avant les routes sensibles.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $retour Chemin local vers lequel renvoyer après vérification.
 * @var string $csrfToken
 */

$view->extend('layouts.auth');
$view->start('content');
?>
<section class="auth-card">
    <h1 class="auth-card__title">Vérification du code secret</h1>
    <p class="auth-card__subtitle">
        Votre session donne accès à l'administration : confirmez votre code
        secret pour continuer.
    </p>

    <form class="form" method="post" action="/administration/verifier" autocomplete="off">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="retour" value="<?= e($retour) ?>">

        <?= $view->include('components.field', [
            'name' => 'code',
            'label' => 'Code secret',
            'type' => 'password',
            'required' => true,
            'autofocus' => true,
            'attributes' => ['inputmode' => 'numeric', 'maxlength' => 9, 'autocomplete' => 'off'],
        ]) ?>

        <button class="button button--primary button--block" type="submit">Vérifier</button>
    </form>

    <p class="auth-card__footer">
        Code secret oublié ? <a href="/code-secret-oublie">Le réinitialiser</a>
    </p>
    <p class="auth-card__footer">
        <a href="/tableau-de-bord">Retour au tableau de bord</a>
    </p>
</section>
<?php $view->stop(); ?>
