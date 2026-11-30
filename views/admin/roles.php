<?php

declare(strict_types=1);

/**
 * Matrice des rôles et permissions, en lecture.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $roles
 * @var array<string, array<int, array<string, mixed>>> $parModule
 * @var array<int, array<int, bool>> $accordees
 */

$view->extend('layouts.app');
$view->start('content');

$modules = [
    'torrent' => 'Torrents',
    'forum' => 'Forum',
    'message' => 'Messages',
    'team' => 'Teams',
    'user' => 'Membres',
    'moderation' => 'Modération',
    'admin' => 'Administration',
];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Rôles et permissions</h1>
        <p class="page__subtitle">
            Qui peut faire quoi, d’un coup d’œil.
        </p>
    </div>
    <div class="page__actions">
        <a class="button button--primary" href="/administration/roles/creer">Créer un rôle</a>
    </div>
</header>

<div class="alert alert--info" role="note">
    <span>
        Les rôles du code suivent le seeder des permissions. Les rôles
        sur-mesure (marqués <strong>•</strong>) sont entièrement gérés depuis
        cette interface et ne seront jamais écrasés par un déploiement.
    </span>
</div>

<?php foreach ($parModule as $module => $permissions) : ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title"><?= e($modules[$module] ?? ucfirst($module)) ?></h2>
        </header>

        <div class="table matrix">
            <table>
                <thead>
                <tr>
                    <th class="matrix__head">Permission</th>
                    <?php foreach ($roles as $role) : ?>
                        <?php // Le nom mène au réglage du rôle : la matrice
                              // sert à repérer, l'écran dédié à corriger. ?>
                        <th class="matrix__role" title="<?= e($role['display_name']) ?>">
                            <a href="/administration/roles/<?= e($role['name']) ?>/modifier">
                                <span><?= e($role['display_name']) ?></span>
                                <?php if ((int) ($role['permissions_customised'] ?? 0) === 1) : ?>
                                    <span class="matrix__custom" title="Réglé à la main, ne suit plus le code">•</span>
                                <?php endif; ?>
                            </a>
                        </th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($permissions as $permission) : ?>
                    <tr>
                        <th class="matrix__head" scope="row">
                            <span class="matrix__name"><?= e($permission['name']) ?></span>
                            <span class="matrix__desc"><?= e($permission['description']) ?></span>
                        </th>
                        <?php foreach ($roles as $role) : ?>
                            <?php $a = isset($accordees[(int) $role['id']][(int) $permission['id']]); ?>
                            <td class="matrix__cell">
                                <span class="matrix__mark<?= $a ? ' matrix__mark--on' : '' ?>"
                                      aria-label="<?= $a ? 'accordée' : 'non accordée' ?>">
                                    <?= $a ? '✓' : '·' ?>
                                </span>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach; ?>
<?php $view->stop(); ?>
