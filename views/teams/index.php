<?php

declare(strict_types=1);

/**
 * Liste des teams.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $teams
 * @var callable(string): bool $can
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Teams</h1>
        <p class="page__subtitle">Des groupes de membres unis autour d'un même centre d'intérêt.</p>
    </div>

    <div class="page__header-actions">
        <a class="button button--ghost" href="/teams/demande">Demander une team</a>

        <?php if ($can('team.manage')) : ?>
            <a class="button button--primary" href="/teams/creer">
                <?= $view->include('components.icon', ['name' => 'plus', 'class' => 'button__icon']) ?>
                Créer une team
            </a>
        <?php endif; ?>
    </div>
</header>

<?php if ($teams === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'users',
        'title' => 'Aucune team pour l\'instant',
        'text' => 'Vous menez une team ? Demandez son ouverture : le staff la créera après vérification.',
    ]) ?>
<?php else : ?>
    <div class="teams">
        <?php foreach ($teams as $team) : ?>
            <article class="card card--interactive team" data-badge-color="<?= e((string) $team['color']) ?>">
                <div class="team__head">
                    <span class="team__mark<?= e((string) ($team['animation_class'] ?? '')) ?>" aria-hidden="true"></span>
                    <div>
                        <h2 class="team__name">
                            <a href="/teams/<?= e($team['slug']) ?>"><?= e($team['name']) ?></a>
                        </h2>
                        <p class="team__leader">
                            <?php if ($team['leader_name'] !== null) : ?>
                                Menée par <?= e($team['leader_name']) ?>
                            <?php else : ?>
                                En attente d'un responsable
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <?php if ($team['description'] !== null && $team['description'] !== '') : ?>
                    <p class="team__description"><?= e($team['description']) ?></p>
                <?php endif; ?>

                <p class="team__stats">
                    <span>
                        <?= $view->include('components.icon', ['name' => 'users', 'class' => 'team__stat-icon']) ?>
                        <?= e($team['member_count']) ?> membre<?= (int) $team['member_count'] > 1 ? 's' : '' ?>
                    </span>
                    <span>
                        <?= $view->include('components.icon', ['name' => 'torrent', 'class' => 'team__stat-icon']) ?>
                        <?= e($team['torrent_count']) ?> torrent<?= (int) $team['torrent_count'] > 1 ? 's' : '' ?>
                    </span>
                </p>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php $view->stop(); ?>
