<?php

declare(strict_types=1);

/**
 * Historique des points bonus : chaque gain, chaque dépense, dans l'ordre.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{items: array<int, array<string, mixed>>, total: int, page: int, pages: int, perPage: int} $history
 */

$view->extend('layouts.app');
$view->start('content');

$items = $history['items'] ?? [];
$page = (int) ($history['page'] ?? 1);
$pages = (int) ($history['pages'] ?? 1);
$total = (int) ($history['total'] ?? 0);

// Libellés des motifs : la vue affiche, elle ne traduit pas de clé technique
// à l'écran. Les motifs de jeu portent un suffixe variable (« mines_win »,
// « dice »…) : ils retombent sur un libellé générique.
$motifsBonus = [
    'seed' => 'Temps de seed',
    'rare_seed' => 'Seed d’une release rare',
    'spend' => 'Achat de ratio',
    'badge' => 'Obtention d’un badge',
    'grant' => 'Attribution du staff',
    'event' => 'Gain d’un concours',
    'purchase' => 'Achat en boutique',
    'gift' => 'Don reçu ou envoyé',
    'mobile_wheel' => 'Roue de la fortune (application)',
    'game' => 'Mini-jeu',
];

$libelle = static function (array $ligne) use ($motifsBonus): string {
    $reason = (string) $ligne['reason'];

    return $motifsBonus[$reason] ?? ($reason === 'game' ? 'Mini-jeu' : $reason);
};
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Historique des points bonus</h1>
        <p class="page__subtitle">
            <a class="page__back" href="/recompenses">&larr; Récompenses</a>
        </p>
    </div>
</header>

<?php if ($items === []) : ?>
    <div class="empty">
        <p class="empty__text">Aucun mouvement de points bonus pour l’instant.</p>
    </div>
<?php else : ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">Mouvements</h2>
            <span class="card__hint"><?= e($total) ?> au total</span>
        </header>

        <div class="table">
            <table>
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Motif</th>
                    <th>Montant</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $ligne) : ?>
                    <?php $delta = (float) $ligne['delta']; ?>
                    <tr>
                        <td><?= e(relative_time((string) $ligne['created_at'])) ?></td>
                        <td><?= e($libelle($ligne)) ?></td>
                        <td>
                            <span class="badge <?= $delta >= 0 ? 'badge--success' : 'badge--danger' ?>">
                                <?= $delta >= 0 ? '+' : '' ?><?= e(number_format($delta, 2, ',', ' ')) ?> pts
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?= $view->include('components.pagination', [
        'url' => '/recompenses/historique',
        'query' => [],
        'page' => $page,
        'pages' => $pages,
    ]) ?>
<?php endif; ?>
<?php $view->stop(); ?>
