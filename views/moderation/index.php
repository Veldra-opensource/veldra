<?php

declare(strict_types=1);

/**
 * Page d'accueil de la modération.
 *
 * Chaque carte mène à un module.
 *
 * Les dernières décisions vivent désormais dans la file de validation : c'est
 * là qu'on décide, c'est donc là que ce qui vient d'être décidé a du sens.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $modules
 * @var int $stale_reports
 * @var array<int, array{level: string, message: string, url: string}> $alerts
 * @var callable(string): bool $can
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Modération</h1>
        <p class="page__subtitle">Outils de modération.</p>
    </div>
</header>

<?php foreach ($alerts as $alert) : ?>
    <div class="alert alert--<?= e($alert['level']) ?>" role="alert">
        <?= e($alert['message']) ?>
        <a href="<?= e($alert['url']) ?>">Ouvrir</a>.
    </div>
<?php endforeach; ?>

<?php if ($modules === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'shield',
        'title' => 'Aucun accès',
        'text' => 'Vous n\'avez pas de permission de modération.',
    ]) ?>
<?php else : ?>
    <div class="hub">
        <?php foreach ($modules as $module) : ?>
            <a class="card card--interactive hub__item" href="<?= e($module['url']) ?>"
               <?php if ($module['id'] === $active ?? '') : ?>aria-current="page"<?php endif; ?>>
                <div class="hub__icon">
                    <?= $view->include('components.icon', ['name' => $module['icon'], 'class' => 'hub__svg']) ?>
                </div>
                <div class="hub__body">
                    <h2 class="hub__title">
                        <?= e($module['label']) ?>
                        <?php if (($module['badge'] ?? null) !== null) : ?>
                            <span class="hub__badge"><?= e($module['badge']) ?></span>
                        <?php endif; ?>
                    </h2>
                    <p class="hub__desc"><?= e($module['description']) ?></p>
                </div>
            </a>
        <?php endforeach; ?>
    </div>

<?php endif; ?>
<?php $view->stop(); ?>
