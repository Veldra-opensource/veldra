<?php

declare(strict_types=1);

/**
 * Formulaire de signalement.
 *
 * Un motif fermé plutôt qu'un texte libre : il permet de trier la file et
 * évite au signaleur d'avoir à rédiger. Le champ de précision reste optionnel.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $subjectType
 * @var int|null $subjectId
 * @var array<string, string> $reasons
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Signaler un contenu</h1>
        <p class="page__subtitle">Le staff sera prévenu et examinera le signalement.</p>
    </div>
</header>

<form class="form form--narrow" method="post" action="/signaler/stocker">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="subject_type" value="<?= e($subjectType) ?>">
    <input type="hidden" name="subject_id" value="<?= e($subjectId) ?>">

    <fieldset class="field">
        <legend class="field__label">Motif <span class="field__required" aria-hidden="true">*</span></legend>

        <?php foreach ($reasons as $value => $label) : ?>
            <label class="field--checkbox">
                <input class="field__checkbox" type="radio" name="reason" value="<?= e($value) ?>" required>
                <span class="field__label"><?= e($label) ?></span>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <div class="field">
        <label class="field__label" for="details">Précisions</label>
        <textarea class="field__input" id="details" name="details" rows="4" maxlength="1000"
                  placeholder="Facultatif : ce qui pose problème, en quelques mots."></textarea>
        <p class="field__hint">Ne recopiez pas le contenu : le staff y a accès.</p>
    </div>

    <div class="form-actions">
        <a class="button button--ghost" href="/">Annuler</a>
        <button class="button button--primary" type="submit">Envoyer le signalement</button>
    </div>
</form>
<?php $view->stop(); ?>
