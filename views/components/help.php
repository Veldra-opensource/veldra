<?php

declare(strict_types=1);

/**
 * Aide contextuelle repliable.
 *
 * Un encart discret, plié par défaut, qui n'encombre pas le formulaire mais
 * répond au doute : conseils d'usage, raccourcis, pièges à éviter.
 *
 * @var string $title
 * @var array<int, string> $items
 */

$title ??= 'Aide';
$items ??= [];
?>
<details class="help">
    <summary class="help__summary">
        <?= $view->include('components.icon', ['name' => 'help', 'class' => 'help__icon']) ?>
        <?= e($title) ?>
    </summary>
    <ul class="help__list">
        <?php foreach ($items as $item) : ?>
            <li><?= e($item) ?></li>
        <?php endforeach; ?>
    </ul>
</details>
