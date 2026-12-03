<?php

declare(strict_types=1);

/**
 * Détail du ratio : ce que chaque torrent a rapporté au membre.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var bool $unlimitedRatio
 * @var array{
 *     rows: array<int, array<string, mixed>>,
 *     totals: array{uploaded: int, downloaded: int, seedtime_seconds: int},
 *     creditedUpload: int,
 *     ratio: float|null,
 *     history: array<int, array<string, mixed>>,
 * } $ratio
 */

$view->extend('layouts.app');
$view->start('content');

$history = $ratio['history'];
$totals = $ratio['totals'];
$creditedUpload = (int) $ratio['creditedUpload'];
$effectiveRatio = $ratio['ratio'];

$envoye = (int) $totals['uploaded'] + $creditedUpload;
$recu = (int) $totals['downloaded'];
$seed = (int) $totals['seedtime_seconds'];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Détail du ratio</h1>
        <p class="page__subtitle">Ce que chaque torrent vous a rapporté, et quand.</p>
    </div>
</header>

<section class="rewards-stats">
    <?= $view->include('components.stat-card', [
        'icon' => 'upload',
        'label' => 'Envoyé',
        'value' => format_bytes($envoye),
        'hint' => $creditedUpload > 0
            ? 'dont ' . format_bytes($creditedUpload) . " d'upload crédité (bonus)"
            : 'partage réel enregistré par le tracker',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'download',
        'label' => 'Reçu',
        'value' => format_bytes($recu),
        'hint' => 'volume total téléchargé',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'clock',
        'label' => 'Temps de seed',
        'value' => format_duration($seed),
        'hint' => 'cumulé sur ces torrents',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'share',
        'label' => 'Ratio effectif',
        'value' => $unlimitedRatio ? 'Illimité' : ($effectiveRatio !== null ? number_format($effectiveRatio, 2, ',', ' ') : '—'),
        'hint' => $unlimitedRatio
            ? 'Dispense acquise après 500 publications validées'
            : '+1 par tranche de 10 Go envoyée, −1 par tranche de 10 Go reçue',
    ]) ?>
</section>

<?php if ($history === []) : ?>
    <div class="card">
        <?= $view->include('components.empty', [
            'icon' => 'share',
            'title' => 'Aucune contribution enregistrée',
            'text' => 'Vos échanges et vos achats apparaîtront ici.',
        ]) ?>
    </div>
<?php else : ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">Historique</h2>
            <p class="card__subtitle">Tout ce qui a donné ou pris du ratio : torrents, achats en boutique, crédit de bienvenue.</p>
        </header>

        <div class="ratio-table__scroll">
        <table class="ranking-table ratio-table">
            <thead>
                <tr>
                    <th scope="col" class="ranking-table__th">Origine</th>
                    <th scope="col" class="ranking-table__th ranking-table__th--value">Envoyé</th>
                    <th scope="col" class="ranking-table__th ranking-table__th--value">Reçu</th>
                    <th scope="col" class="ranking-table__th ranking-table__th--value">Effet sur le ratio</th>
                    <th scope="col" class="ranking-table__th ranking-table__th--value">Seed</th>
                    <th scope="col" class="ranking-table__th ranking-table__th--value">Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $entry) : ?>
                    <?php $effet = (float) $entry['effect']; ?>
                    <tr class="ranking-table__row">
                        <td class="ranking-table__cell ranking-table__cell--member">
                            <span class="ratio-table__kind ratio-table__kind--<?= e($entry['kind']) ?>">
                                <?= e(['torrent' => 'Torrent', 'shop' => 'Boutique', 'signup' => 'Bienvenue', 'wheel' => 'Roue'][$entry['kind']]) ?>
                            </span>
                            <?php if ($entry['link'] !== null) : ?>
                                <a class="ranking-table__name" href="<?= e($entry['link']) ?>"><?= e($entry['label']) ?></a>
                            <?php else : ?>
                                <span class="ranking-table__name"><?= e($entry['label']) ?></span>
                            <?php endif; ?>
                            <span class="ratio-table__meta"><?= e($entry['meta']) ?></span>
                        </td>
                        <td class="ranking-table__cell ranking-table__cell--value">
                            <?= e($entry['sent'] > 0 ? format_bytes((int) $entry['sent']) : '—') ?>
                        </td>
                        <td class="ranking-table__cell ranking-table__cell--value">
                            <?= e($entry['received'] > 0 ? format_bytes((int) $entry['received']) : '—') ?>
                        </td>
                        <td class="ranking-table__cell ranking-table__cell--value ratio-table__effect<?= $effet > 0 ? ' ratio-table__effect--gain' : ($effet < 0 ? ' ratio-table__effect--loss' : '') ?>">
                            <?= e(($effet > 0 ? '+' : '') . number_format($effet, 2, ',', ' ')) ?>
                        </td>
                        <td class="ranking-table__cell ranking-table__cell--value">
                            <?= e($entry['kind'] === 'torrent' ? format_duration((int) $entry['seedtime_seconds']) : '—') ?>
                        </td>
                        <td class="ranking-table__cell ranking-table__cell--value">
                            <?= e(short_date($entry['date'])) ?>
                            <?php if ($entry['since'] !== null && short_date($entry['since']) !== short_date($entry['date'])) : ?>
                                <span class="ratio-table__meta">depuis le <?= e(short_date($entry['since'])) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
