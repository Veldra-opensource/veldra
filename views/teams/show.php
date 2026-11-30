<?php

declare(strict_types=1);

/**
 * Fiche d'une team : présentation, membres et torrents publiés.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $team
 * @var array<int, array<string, mixed>> $members
 * @var bool $isMember
 * @var bool $isLeader
 * @var array<string, mixed> $torrents
 * @var callable(string): bool $can
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$items = $torrents['items'] ?? [];
$page = (int) ($torrents['page'] ?? 1);
$pages = (int) ($torrents['pages'] ?? 1);
$total = (int) ($torrents['total'] ?? 0);
$slug = (string) $team['slug'];
$markClass = (string) ($team['animation_class'] ?? '');
?>
<header class="page__header">
    <div class="team__head team__head--large">
        <span class="team__mark team__mark--large<?= e($markClass) ?>" data-badge-color="<?= e((string) $team['color']) ?>" aria-hidden="true"></span>
        <div>
            <h1 class="page__title"><?= e($team['name']) ?></h1>
            <?php if ($team['description'] !== null && $team['description'] !== '') : ?>
                <p class="page__subtitle"><?= e($team['description']) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="page__header-actions">
        <?php if ($isLeader) : ?>
            <a class="button button--ghost button--small" href="/teams/<?= e($slug) ?>/personnaliser">
                <?= $view->include('components.icon', ['name' => 'settings', 'class' => 'button__icon']) ?>
                Personnaliser
            </a>
        <?php endif; ?>

        <?php if ($isMember) : ?>
            <form method="post" action="/teams/<?= e($slug) ?>/quitter">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                <button class="button button--ghost button--small" type="submit">Quitter la team</button>
            </form>
        <?php else : ?>
            <form method="post" action="/teams/<?= e($slug) ?>/rejoindre">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                <button class="button button--primary button--small" type="submit">Rejoindre la team</button>
            </form>
        <?php endif; ?>
    </div>
</header>

<section class="team-stats">
    <?= $view->include('components.stat-card', [
        'icon' => 'users',
        'label' => 'Membres',
        'value' => (string) count($members),
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'torrent',
        'label' => 'Torrents publiés',
        'value' => (string) $total,
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'clock',
        'label' => 'Créée le',
        'value' => short_date($team['created_at'] ?? null),
    ]) ?>
</section>

<div class="team-layout">
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">Membres</h2>
        </header>

        <?php if ($members === []) : ?>
            <p class="team-layout__empty">Aucun membre pour l'instant.</p>
        <?php else : ?>
            <ul class="member-list">
                <?php foreach ($members as $member) : ?>
                    <li class="member">
                        <?= $view->include('components.avatar', [
                            'username' => (string) $member['username'],
                            'path' => $member['avatar_path'] !== null ? (string) $member['avatar_path'] : null,
                        ]) ?>
                        <div class="member__body">
                            <p class="member__name">
                                <?= e($member['username']) ?>
                                <?php if ($member['role'] === 'leader') : ?>
                                    <span class="badge badge--role">Responsable</span>
                                <?php endif; ?>
                            </p>
                            <p class="member__meta">Membre depuis le <?= e(short_date($member['joined_at'] ?? null)) ?></p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <header class="card__header">
            <h2 class="card__title">Torrents de la team</h2>
        </header>

        <?php if ($items === []) : ?>
            <p class="team-layout__empty">Cette team n'a pas encore publié de torrent.</p>
        <?php else : ?>
            <div class="torrents">
                <?php foreach ($items as $torrent) : ?>
                    <?= $view->include('partials.torrent-item', ['torrent' => $torrent]) ?>
                <?php endforeach; ?>
            </div>

            <?= $view->include('components.pagination', [
                'url' => '/teams/' . $slug,
                'page' => $page,
                'pages' => $pages,
            ]) ?>
        <?php endif; ?>
    </section>
</div>
<?php $view->stop(); ?>
