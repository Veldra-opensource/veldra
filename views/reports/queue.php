<?php

declare(strict_types=1);

/**
 * File des signalements, côté staff.
 *
 * Les plus anciens d'abord : un signalement qui attend est celui qu'il faut
 * traiter, pas le dernier arrivé.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $queue
 * @var array<string, string> $reasons
 * @var string $csrfToken
 * @var callable(string): bool $can
 */

$view->extend('layouts.app');
$view->start('content');

$statuts = ['open' => 'En attente', 'handled' => 'Traités', 'rejected' => 'Écartés'];

// Chaque type d'objet a sa page : le lien doit y mener directement, sinon le
// modérateur doit chercher lui-même ce qui a été signalé. Pour un commentaire
// de torrent, la page porte l'ancre du commentaire.
$lien = static function (array $report): string {
    return match ($report['subject_type']) {
        'forum_post', 'forum_topic' => '/forum/sujets/' . (int) $report['subject_id'],
        'message' => '/messages/' . (int) $report['subject_id'],
        'user' => '/profil/' . (int) $report['subject_id'],
        'torrent_comment' => $report['torrent_id'] !== null
            ? '/torrents/' . (int) $report['torrent_id'] . '#comment-' . (int) $report['subject_id']
            : '#',
        default => '#',
    };
};
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Signalements</h1>
        <p class="page__subtitle"><?= e($queue['counts']['open']) ?> en attente de traitement</p>
    </div>
</header>

<nav class="tabs" aria-label="Filtres des signalements">
    <?php foreach ($statuts as $valeur => $libelle) : ?>
        <a class="tabs__link<?= $queue['status'] === $valeur ? ' tabs__link--active' : '' ?>"
           aria-current="<?= $queue['status'] === $valeur ? 'page' : 'false' ?>"
           href="/moderation/signalements?statut=<?= e($valeur) ?>">
            <?= e($libelle) ?>
            <span class="results__count"><?= e($queue['counts'][$valeur]) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($queue['items'] === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'inbox',
        'title' => 'Rien à traiter',
        'text' => 'Aucun signalement dans cette file.',
    ]) ?>
<?php else : ?>
    <div class="reports">
        <?php foreach ($queue['items'] as $report) : ?>
            <article class="card report">
                <header class="report__head">
                    <?= $view->include('components.badge', [
                        'label' => $reasons[$report['reason']] ?? $report['reason'],
                        'tone' => 'warning',
                    ]) ?>
                    <span class="report__meta">
                        signalé par <?= e($report['reporter_name']) ?>
                        · <?= e(relative_time($report['created_at'])) ?>
                    </span>
                </header>

                <?php if ($report['details'] !== null && $report['details'] !== '') : ?>
                    <p class="report__details"><?= e($report['details']) ?></p>
                <?php endif; ?>

                <p class="report__subject">
                    <a href="<?= e($lien($report)) ?>">
                        Voir le contenu signalé (<?= e($report['subject_type']) ?> #<?= e($report['subject_id']) ?>)
                    </a>
                </p>

                <?php if ($report['status'] !== 'open') : ?>
                    <p class="report__resolution">
                        <?= $report['status'] === 'handled' ? 'Retenu' : 'Écarté' ?>
                        <?php if ($report['handler_name'] !== null) : ?>
                            par <?= e($report['handler_name']) ?>
                        <?php endif; ?>
                        <?php if ($report['resolution'] !== null && $report['resolution'] !== '') : ?>
                            — <?= e($report['resolution']) ?>
                        <?php endif; ?>
                    </p>
                <?php elseif ($can('moderation.handle_reports')) : ?>
                    <form class="report__actions" method="post" action="/moderation/signalements/<?= e($report['id']) ?>/cloturer">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

                        <label class="sr-only" for="resolution-<?= e($report['id']) ?>">Note de traitement</label>
                        <input class="field__input" id="resolution-<?= e($report['id']) ?>" type="text"
                               name="resolution" maxlength="255" placeholder="Note interne (facultatif)">

                        <button class="button button--primary button--small" type="submit" name="decision" value="handled">
                            Retenir
                        </button>
                        <button class="button button--ghost button--small" type="submit" name="decision" value="rejected">
                            Écarter
                        </button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>

    <?= $view->include('components.pagination', [
        'url' => '/moderation/signalements',
        'page' => $queue['page'],
        'pages' => $queue['pages'],
        'query' => ['statut' => $queue['status']],
    ]) ?>
<?php endif; ?>
<?php $view->stop(); ?>
