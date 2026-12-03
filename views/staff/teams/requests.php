<?php

declare(strict_types=1);

/**
 * Demandes de création de team, côté staff.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $pending
 * @var array<int, array<string, mixed>> $closed
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Demandes de team</h1>
        <p class="page__subtitle">
            Des membres demandent à ouvrir leur team. Accepter la crée et en fait
            le demandeur responsable.
        </p>
    </div>
    <a class="button button--ghost" href="/moderation/teams">Toutes les teams</a>
</header>

<div class="alert alert--info" role="status">
    <span>
        Vérifiez que la team est bien la sienne : ses liens doivent mener à des
        releases ou à un profil de membre de cette team sur un autre tracker, au
        même pseudo ou à un pseudo qu'il explique. Dans le doute, refusez en
        disant ce qui manque : il pourra refaire une demande.
    </span>
</div>

<?php if ($pending === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'users',
        'title' => 'Aucune demande en attente',
        'text' => 'Les demandes des membres apparaîtront ici.',
    ]) ?>
<?php else : ?>
    <div class="queue">
        <?php foreach ($pending as $demande) : ?>
            <article class="card queue__item">
                <header class="queue__head">
                    <div>
                        <h2 class="queue__title"><?= e($demande['name']) ?></h2>
                        <p class="queue__meta">
                            Par <?= e($demande['username']) ?>
                            (membre depuis le <?= e(short_date($demande['member_since'] ?? null)) ?>)
                            · déposée <?= e(relative_time((string) $demande['created_at'])) ?>
                        </p>
                    </div>
                    <?php if ($demande['color'] !== null) : ?>
                        <span class="team__mark" data-badge-color="<?= e((string) $demande['color']) ?>" aria-hidden="true"></span>
                    <?php endif; ?>
                </header>

                <p class="team-request__text"><?= e($demande['proof']) ?></p>

                <?php if ($demande['links'] !== []) : ?>
                    <ul class="team-request__links">
                        <?php foreach ($demande['links'] as $lien) : ?>
                            <li>
                                <a href="<?= e($lien) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($lien) ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($demande['description'] !== null) : ?>
                    <p class="queue__meta">Présentation publique : <?= e($demande['description']) ?></p>
                <?php endif; ?>

                <div class="queue__actions">
                    <form method="post" action="/moderation/teams/demandes/<?= (int) $demande['id'] ?>/accepter">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <button class="button button--primary button--small" type="submit"
                                data-confirm="Créer la team « <?= e($demande['name']) ?> » pour <?= e($demande['username']) ?> ?">Accepter</button>
                    </form>

                    <form method="post" action="/moderation/teams/demandes/<?= (int) $demande['id'] ?>/refuser" class="team-request__refuse">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <label class="sr-only" for="reason-<?= (int) $demande['id'] ?>">Motif du refus</label>
                        <input class="field__input" id="reason-<?= (int) $demande['id'] ?>" type="text" name="reason"
                               maxlength="500" required placeholder="Motif du refus, lu par le demandeur">
                        <button class="button button--danger button--small" type="submit">Refuser</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($closed !== []) : ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">Décisions récentes</h2>
        </header>

        <div class="table">
            <table>
                <thead>
                <tr>
                    <th>Team</th>
                    <th>Demandeur</th>
                    <th>Issue</th>
                    <th>Par</th>
                    <th>Quand</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($closed as $demande) : ?>
                    <tr>
                        <td>
                            <?php if ($demande['team_slug'] !== null) : ?>
                                <a href="/teams/<?= e($demande['team_slug']) ?>"><?= e($demande['name']) ?></a>
                            <?php else : ?>
                                <?= e($demande['name']) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= e($demande['username']) ?></td>
                        <td>
                            <?php if ($demande['status'] === 'accepted') : ?>
                                Acceptée
                            <?php else : ?>
                                Refusée<?= $demande['refusal_reason'] !== null ? ' : ' . e($demande['refusal_reason']) : '' ?>
                            <?php endif; ?>
                        </td>
                        <td><?= e($demande['reviewer'] ?? '—') ?></td>
                        <td><?= e(short_date($demande['reviewed_at'] ?? null)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
