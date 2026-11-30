<?php

declare(strict_types=1);

/**
 * Relecture des commentaires de torrents.
 *
 * Les commentaires ne se relisaient qu'un torrent à la fois : une série
 * déposée à la chaîne restait invisible tant que personne ne la signalait.
 * Ici, tout le site d'un seul tenant, du plus récent au plus ancien.
 *
 * Le contenu est affiché en texte brut et non dans son rendu Markdown : on
 * modère ce qui a été écrit, pas ce qu'il donne à l'écran.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{items: array<int, array<string, mixed>>, page: int, pages: int, total: int, search: string} $data
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$items = $data['items'];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Commentaires</h1>
        <p class="page__subtitle">
            <?= e((string) $data['total']) ?> commentaire<?= $data['total'] > 1 ? 's' : '' ?> au total.
            Cochez ceux à retirer.
        </p>
    </div>
</header>

<form class="torrent-filters" method="get" action="/moderation/commentaires" role="search">
    <label class="sr-only" for="recherche">Rechercher un commentaire</label>
    <input class="field__input torrent-filters__input" type="search" id="recherche" name="q"
           value="<?= e($data['search']) ?>" placeholder="Contenu ou pseudo…">
    <button class="button button--primary" type="submit">Rechercher</button>
</form>

<?php if ($items === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'quote',
        'title' => 'Aucun commentaire',
        'text' => $data['search'] === ''
            ? 'Les commentaires déposés sous les torrents apparaîtront ici.'
            : 'Aucun commentaire ne correspond à cette recherche.',
    ]) ?>
<?php else : ?>
    <form method="post" action="/moderation/commentaires/supprimer">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

        <section class="card">
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col" class="table__select">
                                <span class="sr-only">Sélection</span>
                            </th>
                            <th scope="col">Auteur</th>
                            <th scope="col">Commentaire</th>
                            <th scope="col">Torrent</th>
                            <th scope="col">Déposé</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $comment) : ?>
                            <tr>
                                <td>
                                    <input type="checkbox" id="c<?= (int) $comment['id'] ?>"
                                           name="comments[<?= (int) $comment['id'] ?>]" value="1">
                                    <label class="sr-only" for="c<?= (int) $comment['id'] ?>">
                                        Sélectionner ce commentaire
                                    </label>
                                </td>
                                <td>
                                    <a class="table__link" href="/profil/pseudo/<?= e((string) $comment['username']) ?>">
                                        <?= e((string) $comment['username']) ?>
                                    </a>
                                </td>
                                <td class="moderation-comment__text">
                                    <?php if ($comment['parent_id'] !== null) : ?>
                                        <span class="table__muted">réponse —</span>
                                    <?php endif; ?>
                                    <?= e(mb_substr((string) $comment['content'], 0, 400)) ?>
                                </td>
                                <td>
                                    <a class="table__link" href="/torrents/<?= (int) $comment['torrent_id'] ?>">
                                        <?= e((string) $comment['torrent_title']) ?>
                                    </a>
                                </td>
                                <td><?= e(relative_time((string) $comment['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php // Le bouton vit sous le tableau : une suppression se décide
                  // après avoir lu, pas avant. ?>
            <div class="form-actions">
                <button class="button button--danger" type="submit">
                    Supprimer la sélection
                </button>
            </div>
        </section>
    </form>

    <?= $view->include('components.pagination', [
        'page' => $data['page'],
        'pages' => $data['pages'],
        'url' => '/moderation/commentaires' . ($data['search'] === '' ? '' : '?q=' . urlencode($data['search'])),
    ]) ?>
<?php endif; ?>
<?php $view->stop(); ?>
