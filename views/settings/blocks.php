<?php

declare(strict_types=1);

/**
 * Membres bloqués.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $blocks
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

ob_start();
?>
<section class="card settings__card">
<form class="form" method="post" action="/parametres/blocages">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <?= $view->include('components.field', [
        'name' => 'username',
        'label' => 'Bloquer un membre',
        'hint' => 'Son pseudo exact.',
        'required' => true,
        'attributes' => ['maxlength' => 32, 'autocomplete' => 'off'],
    ]) ?>

    <div class="form-actions">
        <button class="button button--primary" type="submit">Bloquer</button>
    </div>
</form>
</section>

<section class="card settings__card">

<?php if ($blocks === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'user',
        'title' => 'Aucun membre bloqué',
        'text' => 'Les membres que vous bloquez apparaîtront ici.',
    ]) ?>
<?php else : ?>
    <ul class="conversation-list">
        <?php foreach ($blocks as $block) : ?>
            <li class="conversation-row">
                <span class="conversation-row__link">
                    <?= $view->include('components.avatar', [
                        'username' => (string) $block['username'],
                        'path' => $block['avatar_path'] !== null ? (string) $block['avatar_path'] : null,
                    ]) ?>
                    <div class="conversation-row__main">
                        <strong><?= e($block['username']) ?></strong>
                        <span class="conversation-row__meta">bloqué <?= e(relative_time($block['created_at'])) ?></span>
                    </div>
                </span>

                <div class="conversation-row__actions">
                    <form method="post" action="/parametres/blocages/<?= e($block['blocked_id']) ?>/supprimer">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <button class="button button--ghost button--small" type="submit">Débloquer</button>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<?php
echo $view->include('settings.partials.layout', [
    'heading' => 'Membres bloqués',
    'intro' => 'Un membre bloqué ne peut plus vous écrire, et vous ne pouvez plus lui écrire non plus. Il n’en est pas informé.',
    'section' => 'blocages',
    'body' => ob_get_clean(),
]);

$view->stop();
