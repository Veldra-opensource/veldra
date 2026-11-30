<?php

declare(strict_types=1);

/**
 * Indicateur chiffré.
 *
 * @var string|null $label  Absent quand la carte qui l'entoure porte déjà le
 *      libellé dans son en-tête : le répéter dans le corps ferait doublon.
 * @var string $value
 * @var string $icon
 * @var string|null $tone  success | info | accent | warning
 * @var string|null $hint
 * @var string|null $link  URL de détail ; rend l'indicateur entier cliquable.
 * @var array{label: string, url: string}|null $action  Bouton explicite, exclusif de $link :
 *      un bouton dans une carte cliquable donnerait deux cibles pour un seul geste.
 * @var AtlasTorrent\Core\View\View $view
 */

$tone ??= null;
$hint ??= null;
$label ??= null;
$action ??= null;
$link ??= null;

if ($action !== null) {
    $link = null;
}
?>
<?php if ($link !== null) : ?>
<a class="stat stat--link" href="<?= e($link) ?>">
<?php else : ?>
<div class="stat">
<?php endif; ?>
    <span class="stat__icon<?= $tone !== null ? ' stat__icon--' . e($tone) : '' ?>">
        <?= $view->include('components.icon', ['name' => $icon]) ?>
    </span>

    <div class="stat__content">
        <?php if ($label !== null) : ?>
            <p class="stat__label"><?= e($label) ?></p>
        <?php endif; ?>
        <p class="stat__value"><?= e($value) ?></p>
        <?php if ($hint !== null) : ?>
            <p class="stat__hint"><?= e($hint) ?></p>
        <?php endif; ?>

        <?php if ($action !== null) : ?>
            <a class="button button--small button--ghost stat__action" href="<?= e($action['url']) ?>">
                <?= e($action['label']) ?>
            </a>
        <?php endif; ?>
    </div>
<?php if ($link !== null) : ?>
</a>
<?php else : ?>
</div>
<?php endif; ?>
