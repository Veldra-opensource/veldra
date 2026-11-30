<?php

declare(strict_types=1);

/**
 * Favoris du membre : ses torrents enregistrés.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $favorites
 */

$view->extend('layouts.app');
$view->start('content');

$items = $favorites['items'] ?? [];
$page = (int) ($favorites['page'] ?? 1);
$pages = (int) ($favorites['pages'] ?? 1);
$total = (int) ($favorites['total'] ?? 0);
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Favoris</h1>
        <p class="page__subtitle">
            <?= $total > 0
                ? e($total) . ' torrent' . ($total > 1 ? 's' : '') . ' enregistré' . ($total > 1 ? 's' : '')
                : 'Aucun favori pour le moment.' ?>
        </p>
    </div>

    <a class="button button--ghost button--small" href="/torrents">Explorer le catalogue</a>
</header>

<?php if ($items === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'star',
        'title' => 'Aucun favori pour l\'instant',
        'text' => 'Cliquez sur l\'étoile d\'un torrent pour le retrouver ici.',
    ]) ?>
<?php else : ?>
    <div class="torrents">
        <?php foreach ($items as $torrent) : ?>
            <?= $view->include('partials.torrent-item', ['torrent' => $torrent]) ?>
        <?php endforeach; ?>
    </div>

    <?= $view->include('components.pagination', [
        'url' => '/favoris',
        'page' => $page,
        'pages' => $pages,
    ]) ?>
<?php endif; ?>
<?php $view->stop(); ?>
