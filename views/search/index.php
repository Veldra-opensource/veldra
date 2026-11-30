<?php

declare(strict_types=1);

/**
 * Résultats de la recherche globale.
 *
 * Trois sections, chacune renvoyant vers la recherche détaillée de son module
 * quand il y a plus de résultats que ce qui tient ici.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $results
 * @var int $minLength
 */

$view->extend('layouts.app');
$view->start('content');

$query = (string) $results['query'];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Recherche</h1>
        <?php if ($query !== '' && !$results['tooShort']) : ?>
            <p class="page__subtitle">
                <?= e($results['total']) ?> résultat<?= $results['total'] > 1 ? 's' : '' ?>
                pour « <?= e($query) ?> »
            </p>
        <?php endif; ?>
    </div>
    <a class="button button--ghost" href="/recherche/avancee">Recherche avancée</a>
</header>

<form class="search search--page" method="get" action="/recherche" role="search">
    <?= $view->include('components.icon', ['name' => 'search', 'class' => 'search__icon']) ?>
    <label class="sr-only" for="recherche-page">Rechercher</label>
    <input
        class="search__input"
        id="recherche-page"
        type="search"
        name="q"
        value="<?= e($query) ?>"
        placeholder="Un torrent, un membre, un sujet…"
        autocomplete="off"
        autofocus
    >
</form>

<?php if ($query === '') : ?>
    <?= $view->include('components.empty', [
        'icon' => 'search',
        'title' => 'Que cherchez-vous ?',
        'text' => 'La recherche couvre les torrents, les sujets du forum, les membres et vos conversations.',
    ]) ?>
<?php elseif ($results['tooShort']) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'search',
        'title' => 'Recherche trop courte',
        'text' => 'Saisissez au moins ' . $minLength . ' caractères.',
    ]) ?>
<?php elseif ($results['total'] === 0) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'search',
        'title' => 'Aucun résultat',
        'text' => 'Aucun torrent, sujet, membre ou message ne correspond à « ' . $query . ' ».',
    ]) ?>
<?php else : ?>
    <div class="results">
        <?php if ($results['torrents']['items'] !== []) : ?>
            <section class="results__section">
                <header class="results__head">
                    <h2 class="results__title">
                        <?= $view->include('components.icon', ['name' => 'torrent', 'class' => 'results__icon']) ?>
                        Torrents
                        <span class="results__count"><?= e($results['torrents']['total']) ?></span>
                    </h2>
                    <?php if ($results['torrents']['total'] > count($results['torrents']['items'])) : ?>
                        <a class="results__more" href="/torrents?q=<?= e(urlencode($query)) ?>">Tout voir</a>
                    <?php endif; ?>
                </header>

                <ul class="results__list">
                    <?php foreach ($results['torrents']['items'] as $torrent) : ?>
                        <li class="results__item">
                            <a class="results__link" href="/torrents/<?= e($torrent['id']) ?>">
                                <strong><?= e($torrent['title']) ?></strong>
                                <span class="results__meta">
                                    <?= e($torrent['category_name']) ?> · par <?= e(
                                        ($torrent['uploader_retired_at'] ?? null) !== null
                                            ? 'Uploader retiré'
                                            : $torrent['uploader_name'],
                                    ) ?>
                                    · <?= e(format_bytes((int) $torrent['size_bytes'])) ?>
                                    · <?= (int) $torrent['seeders'] ?> seedeur<?= (int) $torrent['seeders'] > 1 ? 's' : '' ?>
                                    , <?= (int) $torrent['leechers'] ?> leecher<?= (int) $torrent['leechers'] > 1 ? 's' : '' ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($results['topics']['items'] !== []) : ?>
            <section class="results__section">
                <header class="results__head">
                    <h2 class="results__title">
                        <?= $view->include('components.icon', ['name' => 'forum', 'class' => 'results__icon']) ?>
                        Sujets du forum
                        <span class="results__count"><?= e($results['topics']['total']) ?></span>
                    </h2>
                    <?php if ($results['topics']['total'] > count($results['topics']['items'])) : ?>
                        <a class="results__more" href="/forum/recherche?q=<?= e(urlencode($query)) ?>">Tout voir</a>
                    <?php endif; ?>
                </header>

                <ul class="results__list">
                    <?php foreach ($results['topics']['items'] as $topic) : ?>
                        <li class="results__item">
                            <a class="results__link" href="/forum/sujets/<?= e($topic['id']) ?>">
                                <strong><?= e($topic['title']) ?></strong>
                                <span class="results__meta">
                                    <?= e($topic['forum_name']) ?> · par <?= e($topic['author_name']) ?>
                                    · <?= e($topic['post_count']) ?> message<?= (int) $topic['post_count'] > 1 ? 's' : '' ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($results['users']['items'] !== []) : ?>
            <section class="results__section">
                <header class="results__head">
                    <h2 class="results__title">
                        <?= $view->include('components.icon', ['name' => 'users', 'class' => 'results__icon']) ?>
                        Membres
                        <span class="results__count"><?= e($results['users']['total']) ?></span>
                    </h2>
                </header>

                <ul class="results__list results__list--users">
                    <?php foreach ($results['users']['items'] as $member) : ?>
                        <li class="results__item">
                            <a class="results__link results__link--user" href="/profil/pseudo/<?= e($member['username']) ?>">
                                <?= $view->include('components.avatar', [
                                    'username' => (string) $member['username'],
                                    'path' => $member['avatar_path'] !== null ? (string) $member['avatar_path'] : null,
                                ]) ?>
                                <span>
                                    <strong><?= e($member['username']) ?></strong>
                                    <span class="results__meta">
                                        Niveau <?= e($member['level']) ?> · <?= e($member['reputation']) ?> points
                                    </span>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($results['messages']['items'] !== []) : ?>
            <section class="results__section">
                <header class="results__head">
                    <h2 class="results__title">
                        <?= $view->include('components.icon', ['name' => 'message', 'class' => 'results__icon']) ?>
                        Vos conversations
                        <span class="results__count"><?= e($results['messages']['total']) ?></span>
                    </h2>
                </header>

                <ul class="results__list">
                    <?php foreach ($results['messages']['items'] as $message) : ?>
                        <li class="results__item">
                            <a class="results__link"
                               href="/messages/<?= e($message['conversation_id']) ?>#message-<?= e($message['id']) ?>">
                                <strong>
                                    <?= e($message['subject'] !== '' ? $message['subject'] : 'Conversation') ?>
                                </strong>
                                <span class="results__extract"><?= e(mb_substr((string) $message['content'], 0, 160)) ?></span>
                                <span class="results__meta">
                                    <?= e($message['sender_name']) ?> · <?= e(relative_time($message['created_at'])) ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php $view->stop(); ?>
