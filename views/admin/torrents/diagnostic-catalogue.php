<?php

declare(strict_types=1);

/**
 * Santé du catalogue : ce qui ne tourne pas rond, du plus grave au moins.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{tracker_ok: bool, total: int, compte: array<string, int>, seuil: int, items: list<array{id: int, title: string, is_public: bool, etat: string, seeders: int, leechers: int, public_seeders: int}>, declin: list<array{torrent_id: int, title: string, actuel: int, sommet: int}>} $audit
 */

use AtlasTorrent\Services\Staff\CatalogDiagnosticService;

$view->extend('layouts.app');
$view->start('content');

// La vue affiche : elle ne traduit pas une constante technique à l'écran.
$etats = [
    CatalogDiagnosticService::NON_ENREGISTRE => [
        'label' => 'Non enregistré',
        'tone' => 'danger',
        'texte' => 'Le tracker ignore ce torrent : toute annonce est refusée.',
    ],
    CatalogDiagnosticService::MORT => [
        'label' => 'Sans seedeur',
        'tone' => 'danger',
        'texte' => 'Plus aucune copie complète : le torrent ne peut pas se terminer.',
    ],
    CatalogDiagnosticService::FRAGILE => [
        'label' => 'Fragile',
        'tone' => 'warning',
        'texte' => 'Trop peu de seedeurs pour tenir si l’un d’eux s’arrête.',
    ],
];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Santé du catalogue</h1>
        <p class="page__subtitle">
            <?= e($audit['total']) ?> torrent<?= $audit['total'] > 1 ? 's' : '' ?> en ligne ·
            <a class="page__back" href="/administration/diagnostic">Diagnostiquer un torrent précis</a> ·
            <a class="page__back" href="/administration/diagnostic/comptes">Comptes et tracker</a>
        </p>
    </div>
</header>

<?php if (!$audit['tracker_ok']) : ?>
    <div class="alert alert--warning" role="alert">
        <p>
            <strong>Le tracker ne répond pas.</strong> Impossible de savoir
            quels torrents il connaît : cette page ne peut rien conclure tant
            qu'il est muet.
        </p>
        <p>
            Les torrents ci-dessous ne sont donc pas signalés comme « non
            enregistrés » — ce serait une accusation sans preuve.
        </p>
    </div>
<?php endif; ?>

<div class="stats-grid">
    <?= $view->include('components.stat-card', [
        'icon' => 'alert',
        'label' => 'Non enregistrés',
        'value' => (string) $audit['compte'][CatalogDiagnosticService::NON_ENREGISTRE],
        'tone' => 'danger',
        'hint' => 'inannonçables en l’état',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'download',
        'label' => 'Sans seedeur',
        'value' => (string) $audit['compte'][CatalogDiagnosticService::MORT],
        'tone' => 'danger',
        'hint' => 'aucune copie complète',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'share',
        'label' => 'Fragiles',
        'value' => (string) $audit['compte'][CatalogDiagnosticService::FRAGILE],
        'tone' => 'warning',
        'hint' => $audit['seuil'] . ' seedeur' . ($audit['seuil'] > 1 ? 's' : '') . ' ou moins',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'check',
        'label' => 'Sains',
        'value' => (string) $audit['compte'][CatalogDiagnosticService::SAIN],
        'tone' => 'success',
        'hint' => 'rien à signaler',
    ]) ?>
</div>

<?php if ($audit['declin'] !== []) : ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">Essaims en train de s'effondrer</h2>
            <p class="card__subtitle">
                Ceux-là paraissent encore corrects, mais ont perdu l'essentiel
                de leurs seedeurs. C'est le moment d'agir : une fois à zéro, il
                n'y a plus personne à qui offrir une prime.
            </p>
        </header>

        <div class="table">
            <table>
                <thead>
                <tr>
                    <th>Torrent</th>
                    <th>Sommet récent</th>
                    <th>Aujourd'hui</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($audit['declin'] as $ligne) : ?>
                    <tr>
                        <td><?= e($ligne['title']) ?></td>
                        <td><?= e($ligne['sommet']) ?></td>
                        <td><?= e($ligne['actuel']) ?></td>
                        <td>
                            <a class="button button--small button--ghost"
                               href="/administration/diagnostic/torrents/<?= e($ligne['torrent_id']) ?>">
                                Diagnostiquer
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if ($audit['items'] === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'check',
        'title' => 'Tout le catalogue se porte bien',
        'text' => 'Aucun torrent non enregistré, mort ou fragile.',
    ]) ?>
<?php else : ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">À traiter</h2>
            <p class="card__subtitle">
                Du plus grave au moins. Chaque ligne mène au diagnostic
                détaillé, où se trouvent les boutons de réparation.
            </p>
        </header>

        <div class="table">
            <table>
                <thead>
                <tr>
                    <th>Torrent</th>
                    <th>Problème</th>
                    <th>Seedeurs</th>
                    <th>Leechers</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($audit['items'] as $item) : ?>
                    <?php $etat = $etats[$item['etat']]; ?>
                    <tr>
                        <td>
                            <?= e($item['title']) ?>
                            <span class="muted">— n° <?= e($item['id']) ?></span>
                            <?php if ($item['is_public']) : ?>
                                <?= $view->include('components.badge', [
                                    'label' => 'Public',
                                    'tone' => 'neutral',
                                ]) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= $view->include('components.badge', [
                                'label' => $etat['label'],
                                'tone' => $etat['tone'],
                            ]) ?>
                            <p class="muted"><?= e($etat['texte']) ?></p>
                        </td>
                        <td>
                            <?= e($item['seeders']) ?>
                            <?php if ($item['is_public'] && $item['public_seeders'] > 0) : ?>
                                <span class="muted">+ <?= e($item['public_seeders']) ?> publics</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($item['leechers']) ?></td>
                        <td>
                            <a class="button button--small button--ghost"
                               href="/administration/diagnostic/torrents/<?= e($item['id']) ?>">
                                Diagnostiquer
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
