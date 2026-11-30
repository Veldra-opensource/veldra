<?php

declare(strict_types=1);

/**
 * Page publique des événements et concours communautaires.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{running: list<array<string, mixed>>, upcoming: list<array<string, mixed>>, finished: list<array<string, mixed>>} $groups
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Événements</h1>
        <p class="page__subtitle">
            Des concours ouverts sur une période bornée. Les trois premiers reçoivent
            leurs points bonus automatiquement à la clôture.
        </p>
    </div>
</header>

<?php $hasAny = ($groups['running'] !== [] || $groups['upcoming'] !== [] || $groups['finished'] !== []); ?>

<?php if (!$hasAny) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'trophy',
        'title' => 'Aucun événement',
        'text' => 'Aucun concours n\'est ouvert pour le moment. Revenez bientôt !',
    ]) ?>
<?php else : ?>
    <?php if ($groups['running'] !== []) : ?>
        <section class="stack">
            <h2 class="section__title">En cours</h2>
            <?php foreach ($groups['running'] as $event) : ?>
                <?= $view->include('events.partial-event', [
                    'event' => $event,
                    'open' => true,
                ]) ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($groups['upcoming'] !== []) : ?>
        <section class="stack">
            <h2 class="section__title">À venir</h2>
            <?php foreach ($groups['upcoming'] as $event) : ?>
                <?= $view->include('events.partial-event', [
                    'event' => $event,
                    'open' => false,
                ]) ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($groups['finished'] !== []) : ?>
        <section class="stack">
            <h2 class="section__title">Terminés</h2>
            <?php foreach ($groups['finished'] as $event) : ?>
                <?= $view->include('events.partial-event', [
                    'event' => $event,
                    'open' => false,
                ]) ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php $view->stop(); ?>
