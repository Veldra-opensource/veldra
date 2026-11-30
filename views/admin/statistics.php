<?php

declare(strict_types=1);

/**
 * Chiffres du site.
 *
 * Que des agrégats : la politique Zero Log vaut aussi pour le staff.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $stats
 */

$view->extend('layouts.app');
$view->start('content');

$maxInscriptions = max(1, ...array_map(static fn (array $l): int => (int) $l['total'], $stats['inscriptions'] ?: [['total' => 0]]));
$maxTorrents = max(1, ...array_map(static fn (array $l): int => (int) $l['total'], $stats['torrentsParMois'] ?: [['total' => 0]]));

$dons = $stats['dons'] ?? ['total' => 0, 'donateurs' => 0, 'mois' => 0, 'en_attente' => 0, 'parMoyen' => [], 'parMois' => []];
$maxDons = max(1, ...array_map(static fn (array $l): int => (int) $l['total'], $dons['parMois'] ?: [['total' => 0]]));

// Les montants arrivent en centimes du service : la conversion en euros se
// fait ici, une fois, au moment de l'affichage.
$euros = static fn (int $centimes): string => number_format($centimes / 100, 2, ',', ' ') . ' €';

$moyenLabels = ['card' => 'Carte bancaire', 'crypto' => 'Cryptomonnaie', 'bank' => 'Virement'];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Statistiques</h1>
        <p class="page__subtitle">
            Des totaux, jamais des comportements individuels : le site ne
            conserve aucun historique de navigation, staff compris.
        </p>
    </div>
</header>

<section class="rewards-stats">
    <?= $view->include('components.stat-card', [
        'icon' => 'users', 'label' => 'Membres actifs',
        'value' => (string) $stats['membres']['actifs'],
        'hint' => $stats['membres']['recents'] . ' inscrits sur 30 jours',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'torrent', 'label' => 'Torrents en ligne',
        'value' => (string) $stats['catalogue']['en_ligne'],
        'hint' => $stats['catalogue']['en_attente'] . ' en attente de validation',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'share', 'label' => 'Volume du catalogue',
        'value' => format_bytes($stats['catalogue']['volume']),
        'hint' => $stats['catalogue']['exclusivites'] . ' exclusivités',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'forum', 'label' => 'Sujets du forum',
        'value' => (string) $stats['communaute']['sujets'],
        'hint' => $stats['communaute']['messages_forum'] . ' messages',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'torrent', 'label' => 'Torrents partagés',
        'value' => (string) $stats['catalogue']['avec_seeders'],
        'hint' => 'avec au moins un seedeur actif',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'ratio', 'label' => 'Ratio moyen',
        'value' => number_format((float) $stats['catalogue']['ratio_moyen'], 2),
        'hint' => 'moyenne communauté (membres avec DL > 0)',
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card">
        <header class="card__header"><h2 class="card__title">Tracker</h2></header>

        <?php if (!$stats['tracker']['disponible']) : ?>
            <p class="empty__text">
                Le tracker ne répond pas. Les compteurs de partage affichés
                ailleurs sur le site sont ceux enregistrés localement.
            </p>
        <?php else : ?>
            <dl class="settings__facts">
                <div class="settings__fact"><dt>Pairs connectés</dt><dd><?= e($stats['tracker']['peers']) ?></dd></div>
                <div class="settings__fact"><dt>Torrents suivis</dt><dd><?= e($stats['tracker']['torrents']) ?></dd></div>
                <div class="settings__fact"><dt>Comptes connus</dt><dd><?= e($stats['tracker']['users']) ?></dd></div>
            </dl>
        <?php endif; ?>
    </section>

    <section class="card">
        <header class="card__header"><h2 class="card__title">Communauté</h2></header>
        <dl class="settings__facts">
            <div class="settings__fact"><dt>Teams</dt><dd><?= e($stats['communaute']['teams']) ?></dd></div>
            <div class="settings__fact"><dt>Commentaires</dt><dd><?= e($stats['communaute']['commentaires']) ?></dd></div>
            <div class="settings__fact"><dt>Comptes restreints</dt><dd><?= e($stats['membres']['restreints']) ?></dd></div>
            <div class="settings__fact"><dt>Torrents retirés</dt><dd><?= e($stats['catalogue']['retires']) ?></dd></div>
        <div class="settings__fact"><dt>Torrents freeleech</dt><dd><?= e($stats['catalogue']['freeleech']) ?></dd></div>
        </dl>
    </section>
</div>

<section class="rewards-stats">
    <?= $view->include('components.stat-card', [
        'icon' => 'gift', 'label' => 'Dons encaissés',
        'value' => $euros((int) $dons['total']),
        'hint' => $dons['donateurs'] . ' donateur(s) distinct(s)',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'coins', 'label' => 'Ce mois-ci',
        'value' => $euros((int) $dons['mois']),
        'hint' => 'depuis le 1er du mois',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'clock', 'label' => 'Dons à valider',
        'value' => (string) $dons['en_attente'],
        'hint' => 'crypto et virements en attente',
        'tone' => (int) $dons['en_attente'] > 0 ? 'warning' : 'neutral',
        'link' => (int) $dons['en_attente'] > 0 ? '/moderation/dons' : null,
    ]) ?>
</section>

<?php if ($dons['parMoyen'] !== []) : ?>
    <section class="card">
        <header class="card__header"><h2 class="card__title">Dons par moyen de paiement</h2></header>

        <div class="table">
            <table>
                <thead><tr><th>Moyen</th><th>Dons</th><th>Total</th></tr></thead>
                <tbody>
                <?php foreach ($dons['parMoyen'] as $ligne) : ?>
                    <tr>
                        <td><?= e($moyenLabels[$ligne['method']] ?? $ligne['method']) ?></td>
                        <td><?= e($ligne['count']) ?></td>
                        <td><?= e($euros((int) $ligne['total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if ($dons['parMois'] !== []) : ?>
    <section class="card">
        <header class="card__header"><h2 class="card__title">Dons encaissés par mois</h2></header>

        <ul class="histogram">
            <?php foreach ($dons['parMois'] as $mois) : ?>
                <li class="histogram__bar"
                    data-bar-height="<?= e((int) round((int) $mois['total'] / $maxDons * 100)) ?>">
                    <span class="histogram__value"><?= e($euros((int) $mois['total'])) ?></span>
                    <span class="histogram__label"><?= e($mois['mois']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="card">
    <header class="card__header"><h2 class="card__title">Répartition du catalogue</h2></header>

    <div class="table">
        <table>
            <thead><tr><th>Catégorie</th><th>Torrents</th><th>Volume</th></tr></thead>
            <tbody>
            <?php foreach ($stats['parCategorie'] as $ligne) : ?>
                <tr>
                    <td><?= e($ligne['name']) ?></td>
                    <td><?= e($ligne['total']) ?></td>
                    <td><?= e(format_bytes((int) $ligne['volume'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($stats['inscriptions'] !== []) : ?>
    <section class="card">
        <header class="card__header"><h2 class="card__title">Inscriptions par mois</h2></header>

        <?php // Un histogramme en CSS pur : la hauteur passe par une variable,
              // jamais par un attribut style que la CSP refuserait. ?>
        <ul class="histogram">
            <?php foreach ($stats['inscriptions'] as $mois) : ?>
                <li class="histogram__bar"
                    data-bar-height="<?= e((int) round((int) $mois['total'] / $maxInscriptions * 100)) ?>">
                    <span class="histogram__value"><?= e($mois['total']) ?></span>
                    <span class="histogram__label"><?= e($mois['mois']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if ($stats['torrentsParMois'] !== []) : ?>
    <section class="card">
        <header class="card__header"><h2 class="card__title">Torrents ajoutés par mois</h2></header>

        <ul class="histogram">
            <?php foreach ($stats['torrentsParMois'] as $mois) : ?>
                <li class="histogram__bar"
                    data-bar-height="<?= e((int) round((int) $mois['total'] / $maxTorrents * 100)) ?>">
                    <span class="histogram__value"><?= e($mois['total']) ?></span>
                    <span class="histogram__label"><?= e($mois['mois']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
