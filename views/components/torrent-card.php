<?php

declare(strict_types=1);

/**
 * Carte de torrent.
 *
 * Écrite une fois, utilisée par le tableau de bord, la liste et la recherche.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{name: string, category: string, size: int, seeders: int, leechers: int, uploader: string, url: string} $torrent
 */
?>
<article class="card card--interactive torrent">
    <div class="torrent__head">
        <span class="torrent__thumb"><?= $view->include('components.icon', ['name' => 'torrent']) ?></span>

        <div>
            <h3 class="torrent__name">
                <a href="<?= e($torrent['url']) ?>"><?= e($torrent['name']) ?></a>
            </h3>

            <p class="torrent__meta">
                <span><?= e($torrent['category']) ?></span>
                <span>·</span>
                <span><?= e(format_bytes($torrent['size'])) ?></span>
                <span>·</span>
                <span>par <?= e($torrent['uploader']) ?></span>
            </p>
        </div>
    </div>

    <p class="torrent__peers">
        <span class="torrent__seed">▲ <?= e($torrent['seeders']) ?></span>
        <span class="torrent__leech">▼ <?= e($torrent['leechers']) ?></span>
    </p>

    <div class="torrent__actions">
        <a class="button button--primary button--small" href="<?= e($torrent['url']) ?>/telecharger">
            <?= $view->include('components.icon', ['name' => 'download', 'class' => 'button__icon']) ?>
            Télécharger
        </a>
        <button class="button button--ghost button--small button--icon" type="button" aria-label="Ajouter aux favoris">
            <?= $view->include('components.icon', ['name' => 'star', 'class' => 'button__icon']) ?>
        </button>
    </div>
</article>
