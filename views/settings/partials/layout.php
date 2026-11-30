<?php

declare(strict_types=1);

/**
 * Ossature commune des réglages : en-tête, onglets, contenu.
 *
 * Chaque section fournit son corps déjà rendu ; l'en-tête et la navigation ne
 * sont écrits qu'une fois.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $heading
 * @var string|null $intro
 * @var string $section
 * @var string $body
 */

$intro ??= null;
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Réglages</h1>
        <p class="page__subtitle">Votre compte, votre présentation et ce que le site vous signale.</p>
    </div>
</header>

<div class="settings">
    <?= $view->include('settings.partials.nav', ['section' => $section]) ?>

    <div class="settings__content">
        <header class="settings__head">
            <h2 class="settings__title"><?= e($heading) ?></h2>
            <?php if ($intro !== null) : ?>
                <p class="settings__intro"><?= e($intro) ?></p>
            <?php endif; ?>
        </header>

        <?= $body ?>
    </div>
</div>
