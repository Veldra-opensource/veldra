<?php

declare(strict_types=1);

/**
 * Champ de formulaire réutilisable.
 *
 * Porte son label, son aide et son état d'erreur : la structure accessible est
 * écrite une seule fois plutôt que recopiée dans chaque formulaire (UI.md).
 *
 * L'erreur et la valeur précédente sont lues dans les variables partagées par
 * le middleware de session — un formulaire n'a rien à câbler pour en profiter.
 *
 * @var string $name
 * @var string $label
 * @var string $type
 * @var int|null $rows Nombre de lignes d'un champ textarea.
 * @var string|null $value
 * @var string|null $hint
 * @var bool $required
 * @var bool $autofocus
 * @var array<string, string|int> $attributes
 * @var array<string, array<int, string>> $errors
 * @var array<string, mixed> $old
 */

$type ??= 'text';
$hint ??= null;
$required ??= false;
$autofocus ??= false;
$attributes ??= [];
$errors ??= [];
$old ??= [];

// Les champs de secret ne sont jamais réaffichés : leur valeur ne revient pas
// du serveur (SECURITY.md).
$value ??= is_scalar($old[$name] ?? null) ? (string) $old[$name] : null;

$fieldErrors = $errors[$name] ?? [];
$hasError = $fieldErrors !== [];

$id = 'champ-' . preg_replace('/[^a-z0-9_-]/i', '-', $name);
$hintId = $hint !== null ? $id . '-aide' : null;
$errorId = $hasError ? $id . '-erreur' : null;

$describedBy = array_filter([$hintId, $errorId]);
?>
<div class="field<?= $hasError ? ' field--invalid' : '' ?>">
    <label class="field__label" for="<?= e($id) ?>">
        <?= e($label) ?><?php if ($required) : ?><span class="field__required" aria-hidden="true">*</span><?php endif; ?>
    </label>

    <?php if ($type === 'textarea') : ?>
        <textarea
            class="field__input field__input--textarea"
            id="<?= e($id) ?>"
            name="<?= e($name) ?>"
            rows="<?= e((string) ($rows ?? 10)) ?>"
            <?php if ($required) : ?>required<?php endif; ?>
            <?php if ($autofocus) : ?>autofocus<?php endif; ?>
            <?php if ($hasError) : ?>aria-invalid="true"<?php endif; ?>
            <?php if ($describedBy !== []) : ?>aria-describedby="<?= e(implode(' ', $describedBy)) ?>"<?php endif; ?>
            <?php foreach ($attributes as $attribute => $attributeValue) : ?>
                <?= e($attribute) ?>="<?= e($attributeValue) ?>"
            <?php endforeach; ?>
        ><?= e($value) ?></textarea>
    <?php else : ?>
    <input
        class="field__input"
        id="<?= e($id) ?>"
        type="<?= e($type) ?>"
        name="<?= e($name) ?>"
        value="<?= e($value) ?>"
        <?php if ($required) : ?>required<?php endif; ?>
        <?php if ($autofocus) : ?>autofocus<?php endif; ?>
        <?php if ($hasError) : ?>aria-invalid="true"<?php endif; ?>
        <?php if ($describedBy !== []) : ?>aria-describedby="<?= e(implode(' ', $describedBy)) ?>"<?php endif; ?>
        <?php foreach ($attributes as $attribute => $attributeValue) : ?>
            <?= e($attribute) ?>="<?= e($attributeValue) ?>"
        <?php endforeach; ?>
    >
    <?php endif; ?>

    <?php if ($hasError) : ?>
        <p class="field__error" id="<?= e($errorId) ?>"><?= e($fieldErrors[0]) ?></p>
    <?php elseif ($hint !== null) : ?>
        <p class="field__hint" id="<?= e($hintId) ?>"><?= e($hint) ?></p>
    <?php endif; ?>
</div>
