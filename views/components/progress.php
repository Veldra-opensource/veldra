<?php

declare(strict_types=1);

/**
 * Barre de progression.
 *
 * @var int $percent 0 à 100
 * @var string|null $label
 * @var string|null $value
 * @var string|null $tone success | warning
 */

$percent = max(0, min(100, $percent));
$label ??= null;
$value ??= null;
$tone ??= null;
?>
<div class="progress">
    <?php if ($label !== null || $value !== null) : ?>
        <div class="progress__meta">
            <span><?= e($label ?? '') ?></span>
            <span class="progress__value"><?= e($value ?? '') ?></span>
        </div>
    <?php endif; ?>

    <div class="progress__track" role="progressbar"
         aria-valuenow="<?= e($percent) ?>" aria-valuemin="0" aria-valuemax="100"
         <?php if ($label !== null) : ?>aria-label="<?= e($label) ?>"<?php endif; ?>>
        <div class="progress__bar<?= $tone !== null ? ' progress__bar--' . e($tone) : '' ?>"
             data-progress="<?= e($percent) ?>"></div>
    </div>
</div>
