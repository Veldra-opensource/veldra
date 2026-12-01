<?php

declare(strict_types=1);

/**
 * Ossature commune du wiki : en-tête, sommaire, contenu.
 *
 * Reprend la structure des réglages plutôt que d'en inventer une seconde :
 * même disposition, mêmes classes, donc rien de neuf à apprendre pour le
 * lecteur et rien de neuf à maintenir en CSS.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $heading
 * @var string $intro
 * @var string $section
 * @var array<string, array{title: string, intro: string, icon: string}> $sections
 * @var string $body
 */
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Wiki</h1>
        <p class="page__subtitle">Les guides du site : configuration réseau, API et automatisation.</p>
    </div>
</header>

<div class="settings">
    <?= $view->include('wiki.partials.nav', ['section' => $section, 'sections' => $sections]) ?>

    <div class="settings__content">
        <header class="settings__head">
            <h2 class="settings__title"><?= e($heading) ?></h2>
            <p class="settings__intro"><?= e($intro) ?></p>
        </header>

        <?= $body ?>
    </div>
</div>

<?php $wikiVersion = filemtime(__DIR__ . '/../../../public/assets/js/wiki.js'); ?>
<script src="/assets/js/wiki.js?v=<?= (int) $wikiVersion ?>" type="module"></script>
