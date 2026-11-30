<?php

declare(strict_types=1);

/**
 * Création ou modification d'une offre de la boutique de dons.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed>|null $offer
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$edition = $offer !== null;
$action = $edition
    ? '/administration/donation/offres/' . (int) $offer['id']
    : '/administration/donation/offres/stocker';

$name = $edition ? (string) $offer['name'] : '';
$description = $edition ? (string) $offer['description'] : '';
$price = $edition ? (int) $offer['price_cents'] / 100 : 0;
$allowCustom = $edition && (bool) $offer['allow_custom_amount'];
$rewardType = $edition ? (string) $offer['reward_type'] : 'none';
$rewardValue = $edition ? (int) $offer['reward_value'] : 0;
$position = $edition ? (int) $offer['position'] : 0;
$isActive = $edition ? (bool) $offer['is_active'] : true;

$rewardOptions = [
    'none' => 'Aucun (don pur, sans contrepartie)',
    'bonus_points' => 'Points bonus',
    'freeleech_days' => 'Freeleech personnel (jours)',
    'invite' => 'Invitation(s)',
    'badge' => 'Badge (identifiant du badge)',
];
?>
<header class="page__header">
    <div>
        <h1 class="page__title"><?= $edition ? 'Modifier l’offre' : 'Créer une offre' ?></h1>
        <p class="page__subtitle">
            <a class="page__back" href="/administration/donation/offres">&larr; Toutes les offres</a>
        </p>
    </div>
</header>

<form class="form" method="post" action="<?= e($action) ?>">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <section class="card settings__card">
        <h3 class="settings__section">Présentation</h3>

        <div class="field">
            <label class="field__label" for="offer-name">Nom <span class="field__required">*</span></label>
            <input class="field__input" type="text" id="offer-name" name="name" required maxlength="80" value="<?= e($name) ?>">
        </div>

        <div class="field">
            <label class="field__label" for="offer-description">Description</label>
            <input class="field__input" type="text" id="offer-description" name="description" maxlength="255" value="<?= e($description) ?>">
        </div>
    </section>

    <section class="card settings__card">
        <h3 class="settings__section">Prix</h3>

        <div class="field">
            <label class="field__label" for="offer-price">Prix (€) <span class="field__required">*</span></label>
            <input class="field__input" type="number" id="offer-price" name="price" min="0.5" step="0.01" required value="<?= e($price) ?>">
            <span class="field__hint">Si le montant libre est activé, ce prix devient le minimum accepté.</span>
        </div>

        <label class="field field--checkbox settings__toggle">
            <input class="field__checkbox" type="checkbox" name="allow_custom_amount" value="1" <?= $allowCustom ? 'checked' : '' ?>>
            <span>
                <span class="field__label">Montant libre</span>
                <span class="field__hint">Le membre choisit son montant, au moins égal au prix ci-dessus.</span>
            </span>
        </label>
    </section>

    <section class="card settings__card">
        <h3 class="settings__section">Avantage accordé</h3>

        <div class="field">
            <label class="field__label" for="offer-reward-type">Type d’avantage</label>
            <select class="field__input" id="offer-reward-type" name="reward_type">
                <?php foreach ($rewardOptions as $valeur => $libelle) : ?>
                    <option value="<?= e($valeur) ?>" <?= $rewardType === $valeur ? 'selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label class="field__label" for="offer-reward-value">Valeur</label>
            <input class="field__input" type="number" id="offer-reward-value" name="reward_value" min="0" value="<?= e($rewardValue) ?>">
            <span class="field__hint">
                Points bonus, nombre de jours de freeleech, nombre d’invitations, ou identifiant du badge — selon le type choisi.
            </span>
        </div>
    </section>

    <?php if ($edition) : ?>
        <section class="card settings__card">
            <h3 class="settings__section">Affichage</h3>

            <div class="field">
                <label class="field__label" for="offer-position">Position</label>
                <input class="field__input" type="number" id="offer-position" name="position" min="0" value="<?= e($position) ?>">
                <span class="field__hint">Les offres s’affichent de la plus petite à la plus grande position.</span>
            </div>

            <label class="field field--checkbox settings__toggle">
                <input class="field__checkbox" type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                <span>
                    <span class="field__label">Offre active</span>
                    <span class="field__hint">Désactivée, elle disparaît de la page Donation sans être supprimée.</span>
                </span>
            </label>
        </section>
    <?php endif; ?>

    <div class="form-actions">
        <button class="button button--primary" type="submit"><?= $edition ? 'Enregistrer' : 'Créer' ?></button>
        <a class="button button--ghost" href="/administration/donation/offres">Annuler</a>
    </div>
</form>
<?php $view->stop(); ?>
