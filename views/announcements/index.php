<?php

declare(strict_types=1);

/**
 * Annonces officielles, côté administration.
 *
 * Le formulaire de publication est en tête ; la liste montre l'état actif ou
 * masqué de chaque annonce, avec les actions correspondantes.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $data
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Actualités</h1>
        <p class="page__subtitle">À la publication, chaque membre reçoit une notification menant au post.</p>
    </div>
</header>

<section class="card">
    <h3 class="settings__section">Publier une actualité</h3>
    <form class="form announcement-editor" method="post" action="/administration/annonces/stocker">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

        <?= $view->include('components.field', [
            'name' => 'title',
            'label' => 'Titre',
            'required' => true,
            'attributes' => ['maxlength' => 120],
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'content',
            'label' => 'Contenu (Markdown)',
            'type' => 'textarea',
            'rows' => 6,
            'required' => true,
            'hint' => 'Chaque membre recevra une notification.',
        ]) ?>

        <div class="form__actions">
            <button class="button button--primary" type="submit">Publier et notifier tous les membres</button>
        </div>
    </form>
</section>

<?php if ($data['items'] === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'megaphone',
        'title' => 'Aucune actualité',
        'text' => 'La première actualité apparaîtra ici.',
    ]) ?>
<?php else : ?>
    <div class="announcements">
        <?php foreach ($data['items'] as $announcement) : ?>
            <article class="card announcement">
                <header class="announcement__head">
                    <div>
                        <h2 class="queue__title"><?= e($announcement['title']) ?></h2>
                        <p class="queue__meta">
                            par <?= e($announcement['author_name']) ?>
                            · <?= e(relative_time((string) $announcement['created_at'])) ?>
                        </p>
                    </div>

                    <div class="queue__actions">
                        <?php if ((int) $announcement['is_active'] === 1) : ?>
                            <span class="badge badge--success">Diffusée</span>
                            <form method="post" action="/administration/annonces/<?= e($announcement['id']) ?>/basculer">
                                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="action" value="hide">
                                <button class="button button--ghost button--small" type="submit">Masquer</button>
                            </form>
                        <?php else : ?>
                            <span class="badge badge--neutral">Masquée</span>
                            <form method="post" action="/administration/annonces/<?= e($announcement['id']) ?>/basculer">
                                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="action" value="activate">
                                <button class="button button--primary button--small" type="submit">Réactiver</button>
                            </form>
                        <?php endif; ?>

                        <form method="post" action="/administration/annonces/<?= e($announcement['id']) ?>/supprimer">
                            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                            <button class="button button--danger button--small" type="submit"
                                    data-confirm="Supprimer définitivement cette annonce ?">
                                Supprimer
                            </button>
                        </form>
                    </div>
                </header>

                <div class="markdown"><?= $announcement['content_rendered'] ?></div>
            </article>
        <?php endforeach; ?>
    </div>

    <?= $view->include('components.pagination', [
        'url' => '/administration/annonces',
        'page' => $data['page'],
        'pages' => $data['pages'],
        'query' => [],
    ]) ?>
<?php endif; ?>
<?php $view->stop(); ?>
