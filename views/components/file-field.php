<?php

declare(strict_types=1);

/**
 * Champ de dépôt de fichier.
 *
 * Le widget natif `<input type="file">` est dessiné par le système : il arrive
 * gris, carré, dans une police étrangère à la page, et rien ne permet de le
 * styler. On le garde — c'est lui qui ouvre le sélecteur et porte la valeur —
 * mais masqué derrière un `<label>`, qui lui est stylable et déclenche le même
 * comportement au clic comme au clavier.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $name
 * @var string $label
 * @var string $accept
 * @var string|null $hint
 * @var string|null $icon
 * @var bool $required
 * @var bool $multiple
 * @var string|null $attributes Attributs bruts supplémentaires (data-*).
 */

$hint ??= null;
$icon ??= 'upload';
$required ??= false;
$multiple ??= false;
$attributes ??= '';
$id = $multiple ? rtrim($name, '[]') : $name;
?>
<div class="filedrop" data-filedrop>
    <label class="filedrop__zone" for="<?= e($id) ?>">
        <?= $view->include('components.icon', ['name' => $icon, 'class' => 'filedrop__icon']) ?>

        <span class="filedrop__text">
            <span class="filedrop__label">
                <?= e($label) ?>
                <?php if ($required) : ?><span class="field__required">*</span><?php endif; ?>
            </span>

            <span class="filedrop__action" data-filedrop-name>
                Choisir <?= $multiple ? 'des fichiers' : 'un fichier' ?> ou le glisser ici
            </span>
        </span>

        <input
            class="filedrop__input"
            id="<?= e($id) ?>"
            type="file"
            name="<?= e($name) ?>"
            accept="<?= e($accept) ?>"
            <?= $required ? 'required' : '' ?>
            <?= $multiple ? 'multiple' : '' ?>
            <?= $attributes ?>
        >
    </label>

    <?php if ($hint !== null) : ?>
        <p class="field__hint"><?= $hint ?></p>
    <?php endif; ?>
</div>
