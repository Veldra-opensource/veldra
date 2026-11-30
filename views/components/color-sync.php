<?php

declare(strict_types=1);

/**
 * Sélecteur de couleur synchronisé : roue native, champ hex et aperçu.
 *
 * Les deux entrées écrivent la même valeur (serveur) ; l'aperçu reçoit la
 * variable --badge-color pour montrer le rendu réel (ui.js, initColorSync).
 *
 * @var string $name
 * @var string $label
 * @var string|null $value
 * @var string|null $hint
 */

$value = $value ?? '';
$value = $value !== '' ? $value : '#4f7cff';
$hint = $hint ?? 'Choisissez dans la roue ou saisissez un code hexadécimal (#4f7cff).';
?>
<div class="field">
    <span class="field__label" id="champ-couleur-identite"><?= e($label) ?></span>

    <div class="color-sync" data-color-sync role="group" aria-labelledby="champ-couleur-identite">
        <input
            type="color"
            class="color-sync__picker"
            data-color-picker
            value="<?= e($value) ?>"
            aria-label="Choisir la couleur de la team"
        >

        <input
            type="text"
            class="field__input color-sync__hex"
            name="<?= e($name) ?>"
            data-color-hex
            value="<?= e($value) ?>"
            maxlength="7"
            pattern="^#[0-9a-fA-F]{6}$"
            placeholder="#4f7cff"
            autocomplete="off"
        >

        <span class="team__mark team__mark--lg color-sync__preview" data-color-preview data-badge-color="<?= e($value) ?>" aria-hidden="true"></span>
    </div>

    <p class="field__hint"><?= e($hint) ?></p>
</div>