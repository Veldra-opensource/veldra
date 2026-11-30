<?php

declare(strict_types=1);

/**
 * Formulaire de création d'un rôle sur-mesure.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Créer un rôle</h1>
        <p class="page__subtitle">
            <a class="page__back" href="/administration/roles">&larr; Toute la matrice</a>
        </p>
    </div>
</header>

<div class="alert alert--info" role="note">
    <span>
        Un rôle sur-mesure est géré entièrement depuis cette interface.
        Le code ne le connaît pas : il ne sera jamais écrasé par un déploiement.
        Ses permissions se définissent à l'étape suivante.
    </span>
</div>

<form class="form" method="post" action="/administration/roles/stocker">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <section class="card settings__card">
        <h3 class="settings__section">Identité</h3>

        <div class="field">
            <label class="field__label" for="role-name">Nom technique <span class="field__required">*</span></label>
            <input class="field__input" type="text" id="role-name" name="name"
                   pattern="[a-z][a-z0-9_]{1,48}[a-z0-9]" required maxlength="50"
                   placeholder="ex. vip_or, beta_tester">
            <span class="field__hint">Minuscules, chiffres et _ uniquement. Sert dans les URLs et le code — ne peut pas être modifié après création.</span>
        </div>

        <div class="field">
            <label class="field__label" for="role-display">Nom affiché <span class="field__required">*</span></label>
            <input class="field__input" type="text" id="role-display" name="display_name"
                   required maxlength="80" placeholder="ex. VIP Or">
            <span class="field__hint">Vu par tous les membres qui ont ce rôle visible sur leur profil.</span>
        </div>

        <div class="field">
            <label class="field__label" for="role-description">Description</label>
            <input class="field__input" type="text" id="role-description" name="description"
                   maxlength="255" placeholder="Rôle réservé aux membres VIP Gold…">
            <span class="field__hint">Visible dans la matrice des rôles, pour le staff.</span>
        </div>

        <div class="field">
            <label class="field__label" for="role-color">Couleur</label>
            <input class="field__input field__input--color" type="color" id="role-color" name="color" value="#8b949e">
            <span class="field__hint">Couleur du badge affiché sur le profil.</span>
        </div>
    </section>

    <section class="card settings__card">
        <h3 class="settings__section">Hiérarchie</h3>

        <div class="field">
            <label class="field__label" for="role-level">Niveau (0–255)</label>
            <input class="field__input" type="number" id="role-level" name="level"
                   min="0" max="255" value="0">
            <span class="field__hint">Détermine le rang dans la hiérarchie. 0 = membre, 100 = modo, 200 = admin (à titre indicatif).</span>
        </div>

        <div class="field">
            <label class="field__label" for="role-priority">Priorité (0–65535)</label>
            <input class="field__input" type="number" id="role-priority" name="priority"
                   min="0" max="65535" value="0">
            <span class="field__hint">Départage les rôles de même niveau — le plus élevé s'affiche en premier.</span>
        </div>

        <label class="field field--checkbox settings__toggle">
            <input class="field__checkbox" type="checkbox" name="is_staff" value="1">
            <span>
                <span class="field__label">Rôle de staff</span>
                <span class="field__hint">Les membres avec ce rôle auront accès à la navigation staff.</span>
            </span>
        </label>
    </section>

    <div class="form-actions">
        <button class="button button--primary" type="submit">Créer et définir les permissions</button>
        <a class="button button--ghost" href="/administration/roles">Annuler</a>
    </div>
</form>
<?php $view->stop(); ?>
