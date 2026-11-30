<?php

declare(strict_types=1);

/**
 * État vide.
 *
 * Dit explicitement pourquoi il n'y a rien à afficher : sans cela l'utilisateur
 * ne sait pas distinguer « aucune donnée » de « quelque chose a échoué ».
 *
 * @var string $title
 * @var string $text
 * @var string $icon
 * @var AtlasTorrent\Core\View\View $view
 */
?>
<div class="empty">
    <span class="empty__icon"><?= $view->include('components.icon', ['name' => $icon]) ?></span>
    <p class="empty__title"><?= e($title) ?></p>
    <p class="empty__text"><?= e($text) ?></p>
</div>
