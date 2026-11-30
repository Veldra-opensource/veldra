<?php

declare(strict_types=1);

/**
 * Étiquette.
 *
 * @var string $label
 * @var string|null $tone   success | warning | danger | info | neutral
 * @var string|null $color  Couleur libre (rôle) — passée par variable CSS,
 *                          jamais par attribut style que la CSP bloquerait.
 */

$tone ??= 'neutral';
$color ??= null;

// La couleur venant de la base est filtrée : seule une notation hexadécimale
// est acceptée, pour qu'aucune valeur arbitraire n'atteigne la feuille de style.
$safeColor = $color !== null && preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) === 1 ? $color : null;
?>
<?php if ($safeColor !== null) : ?>
    <span class="badge badge--role" data-badge-color="<?= e($safeColor) ?>"><?= e($label) ?></span>
<?php else : ?>
    <span class="badge badge--<?= e($tone) ?>"><?= e($label) ?></span>
<?php endif; ?>
