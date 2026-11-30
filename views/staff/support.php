<?php

declare(strict_types=1);

/**
 * Demandes d'aide à la connexion, côté staff.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $pending
 * @var array<int, array<string, mixed>> $handled
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Demandes d’aide</h1>
        <p class="page__subtitle">
            Membres qui ne peuvent plus se connecter et n’ont plus aucun moyen
            de le prouver seuls.
        </p>
    </div>
</header>

<div class="alert alert--info" role="status">
    <span>
        Une demande n’est pas une preuve. Vérifiez ce qui est vérifiable :
        torrents publiés, sujets ouverts sur le forum, teams, ancienneté,
        volumes partagés. Les messages privés ne sont pas consultables — même
        par vous — et ne peuvent donc servir à rien ici. Répondez ensuite à
        l’adresse indiquée, hors du site ; clôturer l’efface.
    </span>
</div>

<?php if ($pending === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'inbox',
        'title' => 'Aucune demande en attente',
        'text' => 'Personne n’attend derrière la porte.',
    ]) ?>
<?php else : ?>
    <div class="queue">
        <?php foreach ($pending as $demande) : ?>
            <article class="card queue__item">
                <header class="queue__head">
                    <div>
                        <h2 class="queue__title"><?= e($demande['username']) ?></h2>
                        <p class="queue__meta">
                            Déposée <?= e(relative_time((string) $demande['created_at'])) ?>
                            <?php if ($demande['last_seen'] !== null) : ?>
                                · dernière connexion déclarée : <?= e($demande['last_seen']) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </header>

                <dl class="settings__facts">
                    <div class="settings__fact">
                        <dt>Adresse de réponse</dt>
                        <dd><?= e($demande['contact_email']) ?></dd>
                    </div>
                </dl>

                <?php if ($demande['message'] !== null) : ?>
                    <p class="support__message"><?= e($demande['message']) ?></p>
                <?php endif; ?>

                <div class="queue__actions">
                    <form method="post" action="/moderation/demandes/<?= e($demande['id']) ?>/cloturer">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="status" value="handled">
                        <button class="button button--primary button--small" type="submit">Traitée</button>
                    </form>

                    <form method="post" action="/moderation/demandes/<?= e($demande['id']) ?>/cloturer">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="status" value="rejected">
                        <button class="button button--danger button--small" type="submit"
                                data-confirm="Rejeter cette demande ?">Rejetée</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($handled !== []) : ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">Demandes closes</h2>
        </header>

        <div class="table">
            <table>
                <thead>
                <tr>
                    <th>Pseudo</th>
                    <th>Issue</th>
                    <th>Par</th>
                    <th>Quand</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($handled as $demande) : ?>
                    <tr>
                        <td><?= e($demande['username']) ?></td>
                        <td><?= $demande['status'] === 'handled' ? 'Traitée' : 'Rejetée' ?></td>
                        <td><?= e($demande['handler'] ?? '—') ?></td>
                        <td><?= e(short_date($demande['handled_at'] ?? null)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
