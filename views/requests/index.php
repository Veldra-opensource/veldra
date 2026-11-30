<?php

declare(strict_types=1);

/**
 * Demandes de contenu : liste des titres réclamés par la communauté.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{item: array<int, mixed>, page: int, pages: int, total: int} $pagination
 * @var int $currentUserId
 * @var bool $canFill
 */

$view->extend('layouts.app');
$view->start('content');

$items = $pagination['items'];
?>
<header class="page__header page__header--wrap">
    <div>
        <h1 class="page__title">Demandes de contenu</h1>
        <p class="page__subtitle">
            <?= e($pagination['total']) ?> demande<?= $pagination['total'] > 1 ? 's' : '' ?>
            — réclamez un titre absent du catalogue.
        </p>
    </div>

    <a class="button button--primary" href="/demandes/creer">
        <?= $view->include('components.icon', ['name' => 'sparkle', 'class' => 'button__icon']) ?>
        Nouvelle demande
    </a>
</header>

<?php if ($items === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'search',
        'title' => 'Aucune demande',
        'text' => 'Soyez le premier à réclamer un contenu.',
    ]) ?>
<?php else : ?>
    <div class="request-list">
        <?php foreach ($items as $item) : ?>
            <article class="card request<?= $item['status'] === 'filled' ? ' request--filled' : '' ?>">
                <header class="card__header">
                    <h2 class="card__title"><?= e($item['title']) ?></h2>
                    <span class="badge<?= $item['status'] === 'filled' ? ' badge--success' : '' ?>">
                        <?= $item['status'] === 'filled' ? 'Remplie' : 'Ouverte' ?>
                    </span>
                </header>

                <div class="card__body">
                    <?php if ($item['description'] !== null) : ?>
                        <p class="request__desc"><?= e($item['description']) ?></p>
                    <?php endif; ?>

                    <?php if ($item['reference_url'] !== null) : ?>
                        <p class="request__ref">
                            <a href="<?= e($item['reference_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($item['reference_url']) ?></a>
                        </p>
                    <?php endif; ?>

                    <p class="request__meta">
                        <?php if ($item['category_name'] !== null) : ?>
                            <?= e($item['category_name']) ?> ·
                        <?php endif; ?>
                        <?php if ($item['year'] !== null) : ?>
                            <?= e((string) $item['year']) ?> ·
                        <?php endif; ?>
                        par <strong><?= e($item['requester_name']) ?></strong>
                        · <?= e(relative_time($item['created_at'])) ?>
                    </p>

                    <?php if ($item['status'] === 'filled' && $item['torrent_id'] !== null) : ?>
                        <p class="request__filled">
                            Remplie par
                            <a href="/torrents/<?= e($item['torrent_id']) ?>"><?= e($item['torrent_title']) ?></a>
                        </p>
                    <?php endif; ?>

                    <?php if ($item['status'] !== 'filled' && ((int) $item['user_id'] === $currentUserId || $canFill)) : ?>
                        <div class="request__actions">
                            <?php if ((int) $item['user_id'] === $currentUserId) : ?>
                                <form method="post" action="/demandes/<?= e($item['id']) ?>/supprimer" data-confirm="Retirer cette demande ?">
                                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                    <button class="button button--ghost button--small" type="submit">Retirer</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($canFill) : ?>
                                <form method="post" action="/demandes/<?= e($item['id']) ?>/remplir">
                                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                    <button class="button button--ghost button--small" type="submit">Marquer remplie</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <?= $view->include('components.pagination', [
        'url' => '/demandes',
        'page' => $pagination['page'],
        'pages' => $pagination['pages'],
    ]) ?>
<?php endif; ?>
<?php $view->stop(); ?>
