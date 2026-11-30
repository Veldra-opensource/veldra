<?php

declare(strict_types=1);

/**
 * Accueil du forum : catégories et leurs forums.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array{id: int, name: string, slug: string, description: string|null, forums: array<int, mixed>}> $categories
 * @var callable(string): bool $can
 */

$view->extend('layouts.app');
$view->start('content');

$lastForums = 0;
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Forum</h1>
        <p class="page__subtitle">Discussions, entraide et annonces de la communauté.</p>
    </div>

    <form class="forum-search" method="get" action="/forum/recherche" role="search">
        <label class="sr-only" for="forum-q">Rechercher un sujet</label>
        <input class="field__input forum-search__input" type="search" id="forum-q" name="q" placeholder="Rechercher un sujet…">
        <button class="button button--primary" type="submit">Rechercher</button>
    </form>
</header>

<div class="forum">
    <?php foreach ($categories as $category) : ?>
        <section id="forum-category-<?= e($category['slug']) ?>" class="forum-category">
            <header class="forum-category__header">
                <h2 class="forum-category__name"><?= e($category['name']) ?></h2>
                <?php if ($category['description'] !== null) : ?>
                    <p class="forum-category__desc"><?= e($category['description']) ?></p>
                <?php endif; ?>
            </header>

            <div class="forum__list">
                <?php foreach ($category['forums'] as $forum) : ?>
                    <a class="forum-row" href="/forum/<?= e($forum['slug']) ?>">
                        <span class="forum-row__icon" aria-hidden="true">
                            <?= $view->include('components.icon', ['name' => 'forum', 'class' => 'forum-row__svg']) ?>
                        </span>

                        <span class="forum-row__main">
                            <span class="forum-row__name">
                                <?= e($forum['name']) ?>
                                <?php if ((int) ($forum['unread_count'] ?? 0) > 0) : ?>
                                    <span class="badge badge--accent" title="Sujets avec du nouveau">
                                        <?= e($forum['unread_count']) ?>
                                    </span>
                                <?php endif; ?>
                            </span>
                            <?php if ($forum['description'] !== null) : ?>
                                <span class="forum-row__desc"><?= e($forum['description']) ?></span>
                            <?php endif; ?>
                        </span>

                        <span class="forum-row__counts">
                            <span class="forum-row__count">
                                <strong><?= e(number_format($forum['topic_count'], 0, ',', ' ')) ?></strong>
                                sujet<?= $forum['topic_count'] > 1 ? 's' : '' ?>
                            </span>
                            <span class="forum-row__count">
                                <strong><?= e(number_format($forum['post_count'], 0, ',', ' ')) ?></strong>
                                message<?= $forum['post_count'] > 1 ? 's' : '' ?>
                            </span>
                        </span>

                        <span class="forum-row__last">
                            <?php if ($forum['last_topic_title'] !== null) : ?>
                                <span class="forum-row__last-title"><?= e($forum['last_topic_title']) ?></span>
                                <span class="forum-row__last-meta">
                                    par <?= e($forum['last_poster_name']) ?>
                                    · <?= e(relative_time($forum['last_post_at'])) ?>
                                </span>
                            <?php else : ?>
                                <span class="forum-row__last-meta">Aucun message</span>
                            <?php endif; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php ++$lastForums; ?>
    <?php endforeach; ?>

    <?php if ($categories === []) : ?>
        <?= $view->include('components.empty', [
            'icon' => 'forum',
            'title' => 'Le forum se prépare',
            'text' => 'Les catégories de discussion n’ont pas encore été créées.',
        ]) ?>
    <?php endif; ?>
</div>
<?php $view->stop(); ?>
