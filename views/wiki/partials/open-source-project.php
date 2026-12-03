<?php

declare(strict_types=1);

/**
 * Panneau d'un projet open source dans le wiki.
 *
 * Les trois projets suivent le même plan (présentation, contenu, installation,
 * vie privée) : un lecteur qui change d'onglet retrouve chaque chose au même
 * endroit.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $project
 * @var bool $visible
 */
?>
<div
    class="wiki-panel"
    id="projet-<?= e($project['id']) ?>"
    role="tabpanel"
    aria-labelledby="onglet-<?= e($project['id']) ?>"
    data-panel="<?= e($project['id']) ?>"
    <?= $visible ? '' : 'hidden' ?>>

    <section class="card settings__card os-project">
        <div class="os-project__head">
            <span class="os-project__icon">
                <?= $view->include('components.icon', ['name' => $project['icon'], 'class' => 'os-project__svg']) ?>
            </span>
            <div>
                <h3 class="os-project__name"><?= e($project['name']) ?></h3>
                <p class="os-project__tagline"><?= e($project['tagline']) ?></p>
            </div>
        </div>

        <p class="settings__note"><?= e($project['summary']) ?></p>

        <dl class="wiki-facts">
            <?php foreach ($project['facts'] as $fact) : ?>
                <div class="wiki-facts__row">
                    <dt><?= e($fact['label']) ?></dt>
                    <dd><?= e($fact['value']) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>

        <div class="os-project__actions">
            <a class="button button--primary" href="<?= e($project['repo']) ?>" target="_blank" rel="noopener noreferrer">
                <?= $view->include('components.icon', ['name' => 'code', 'class' => 'os-link-icon']) ?>
                Voir le code
            </a>
            <?php if ($project['download'] !== null) : ?>
                <a class="button button--ghost" href="<?= e($project['download']) ?>" target="_blank" rel="noopener noreferrer">
                    <?= $view->include('components.icon', ['name' => 'download', 'class' => 'os-link-icon']) ?>
                    Télécharger la dernière version
                </a>
            <?php endif; ?>
        </div>
    </section>

    <section class="card settings__card">
        <h3 class="settings__section">Ce qu'il contient</h3>
        <ul class="os-features">
            <?php foreach ($project['features'] as $feature) : ?>
                <li class="os-features__item">
                    <strong class="os-features__title"><?= e($feature['title']) ?></strong>
                    <span class="os-features__text"><?= e($feature['text']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card settings__card">
        <h3 class="settings__section"><?= e($project['stepsTitle']) ?></h3>
        <ol class="wiki-steps">
            <?php foreach ($project['steps'] as $step) : ?>
                <li><?= e($step) ?></li>
            <?php endforeach; ?>
        </ol>

        <?= $view->include('wiki.partials.code', [
            'code' => $project['code']['content'],
            'language' => $project['code']['language'],
            'label' => $project['code']['label'],
        ]) ?>
    </section>

    <section class="card settings__card">
        <h3 class="settings__section">Sécurité et vie privée</h3>
        <ul class="wiki-list">
            <?php foreach ($project['privacy'] as $point) : ?>
                <li><?= e($point) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>
