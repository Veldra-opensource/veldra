<?php

declare(strict_types=1);

/**
 * Publication directe par team.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $teams
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Teams</h1>
        <p class="page__subtitle">
            Une team marquée « publication directe » met ses torrents en ligne sans passer
            par la file de validation, même pour un membre qui n'a pas individuellement ce
            droit.
        </p>
    </div>
    <div class="page__header-actions">
        <a class="button button--ghost" href="/moderation/teams/demandes">Demandes des membres</a>
        <a class="button button--primary" href="/moderation/teams/creer">Nouvelle team</a>
    </div>
</header>

<?php if ($teams === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'users',
        'title' => 'Aucune team',
        'text' => 'Aucune team n\'a encore été créée.',
    ]) ?>
<?php else : ?>
    <div class="table card">
        <table>
            <thead>
                <tr>
                    <th>Team</th>
                    <th>Responsable</th>
                    <th>Membres</th>
                    <th>Torrents actifs</th>
                    <th>Publication directe</th>
                    <th class="table__actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($teams as $team) : ?>
                    <tr>
                        <td>
                            <a href="/teams/<?= e((string) $team['slug']) ?>">
                                <strong><?= e((string) $team['name']) ?></strong>
                            </a>
                        </td>
                        <td><?= e((string) ($team['leader_name'] ?? '—')) ?></td>
                        <td><?= (int) $team['member_count'] ?></td>
                        <td><?= (int) $team['torrent_count'] ?></td>
                        <td>
                            <span class="badge <?= (int) $team['publish_direct'] === 1 ? 'badge--success' : 'badge--neutral' ?>">
                                <?= (int) $team['publish_direct'] === 1 ? 'Activée' : 'Désactivée' ?>
                            </span>
                        </td>
                        <td class="table__actions">
                            <a class="button button--ghost button--small" href="/moderation/teams/<?= (int) $team['id'] ?>/modifier">Gérer</a>
                            <form method="post" action="/moderation/teams/<?= (int) $team['id'] ?>/basculer" class="staff-team__inline-form">
                                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                <button class="button button--ghost button--small" type="submit">
                                    <?= (int) $team['publish_direct'] === 1 ? 'Désactiver' : 'Activer' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
