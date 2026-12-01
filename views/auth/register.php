<?php

declare(strict_types=1);

/**
 * Formulaire d'inscription.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $csrfToken
 * @var int $secretCodeMax
 */

use AtlasTorrent\Validators\CredentialStrength;

$view->extend('layouts.auth');
$view->start('content');
?>
<section class="auth-card auth-card--wide">
    <h1 class="auth-card__title">Créer un compte</h1>
    <p class="auth-card__subtitle">
        Aucune adresse email n'est demandée. Votre compte repose sur trois éléments
        que vous seul connaissez.
    </p>

    <form class="form" method="post" action="/inscription" autocomplete="off" data-credential-export data-live-errors>
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

        <?= $view->include('components.help', [
            'title' => 'Bien choisir ses identifiants',
            'items' => [
                'Le pseudo est public : tout le monde le voit sur le forum et les classements.',
                'Le mot de passe ne se récupère pas. Aucun email n\'est lié au compte : s\'il est oublié, le code secret seul permet de reprendre la main.',
                'Le code secret doit rester personnel. Il ne sert pas de mot de passe de rechange à partager.',
            ],
        ]) ?>

        <?php if ($inviteOnly ?? false) : ?>
            <?php // En tête du formulaire : sans invitation valide, remplir le
                  // reste ne sert à rien, autant le savoir en premier. ?>
            <?= $view->include('components.field', [
                'name' => 'invite_code',
                'label' => 'Code d’invitation',
                'required' => true,
                'value' => ($inviteCode ?? '') !== '' ? $inviteCode : null,
                'hint' => 'L’inscription est réservée aux personnes invitées par un membre.',
                'attributes' => ['maxlength' => 40, 'autocomplete' => 'off'],
            ]) ?>
        <?php endif; ?>

        <?= $view->include('components.field', [
            'name' => 'username',
            'label' => 'Pseudo',
            'required' => true,
            'autofocus' => true,
            'hint' => 'De 3 à 32 caractères : lettres, chiffres, tirets et underscores.',
            'attributes' => ['maxlength' => 32, 'autocomplete' => 'username'],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'password',
            'label' => 'Mot de passe',
            'type' => 'password',
            'required' => true,
            'hint' => 'Au moins ' . CredentialStrength::PASSWORD_MIN . ' caractères. Une phrase est plus sûre et plus facile à retenir.',
            'attributes' => [
                'autocomplete' => 'new-password',
                'minlength' => CredentialStrength::PASSWORD_MIN,
                'data-force' => 'password',
            ],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'password_confirmation',
            'label' => 'Confirmer le mot de passe',
            'type' => 'password',
            'required' => true,
            'attributes' => ['autocomplete' => 'new-password'],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'secret_code',
            'label' => 'Code secret',
            'type' => 'password',
            'required' => true,
            'hint' => 'Exactement ' . CredentialStrength::SECRET_CODE_DIGITS . ' chiffres. Il sert de second mot de passe, et suffit à reprendre le compte : évitez une date.',
            'attributes' => [
                'inputmode' => 'numeric',
                'maxlength' => CredentialStrength::SECRET_CODE_DIGITS,
                'autocomplete' => 'off',
                'data-force' => 'secret',
            ],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'secret_code_confirmation',
            'label' => 'Confirmer le code secret',
            'type' => 'password',
            'required' => true,
            'attributes' => [
                'inputmode' => 'numeric',
                'maxlength' => CredentialStrength::SECRET_CODE_DIGITS,
                'autocomplete' => 'off',
            ],
        ]) ?>

        <div class="field field--checkbox">
            <input class="field__checkbox" type="checkbox" id="champ-terms" name="terms" value="1" required>
            <label class="field__label" for="champ-terms">
                J'accepte le règlement du site.
            </label>
        </div>

        <input type="hidden" name="credential_export_id" value="">
        <button class="button button--primary button--block" type="submit">Créer mon compte</button>
    </form>

    <p class="auth-card__footer">
        Déjà inscrit ? <a href="/connexion">Se connecter</a>
    </p>
</section>
<?php $view->stop(); ?>
