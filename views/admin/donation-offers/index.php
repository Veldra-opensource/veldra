<?php

declare(strict_types=1);

/**
 * Offres de la boutique de dons.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $offers
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$rewardLabels = [
    'bonus_points' => 'Points bonus',
    'freeleech_days' => 'Freeleech (jours)',
    'invite' => 'Invitation(s)',
    'badge' => 'Badge',
    'none' => 'Aucun (don pur)',
];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Offres de la boutique de dons</h1>
        <p class="page__subtitle">
            <a class="page__back" href="/administration/donation">&larr; Réglages de la donation</a>
        </p>
    </div>
    <div class="page__actions">
        <a class="button button--primary" href="/administration/donation/offres/creer">Créer une offre</a>
    </div>
</header>

<?php if ($offers === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'gift',
        'title' => 'Aucune offre',
        'text' => 'Créez une première offre pour que la boutique de dons apparaisse aux membres.',
    ]) ?>
<?php else : ?>
    <section class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th scope="col">Nom</th>
                    <th scope="col">Prix</th>
                    <th scope="col">Avantage</th>
                    <th scope="col">Statut</th>
                    <th scope="col"></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($offers as $offer) : ?>
                    <tr>
                        <td>
                            <?= e($offer['name']) ?>
                            <?php if ((bool) $offer['allow_custom_amount']) : ?>
                                <span class="table__muted">(montant libre)</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e(number_format((int) $offer['price_cents'] / 100, 2, ',', ' ')) ?> €</td>
                        <td>
                            <?= e($rewardLabels[$offer['reward_type']] ?? $offer['reward_type']) ?>
                            <?php if ((int) $offer['reward_value'] > 0 && $offer['reward_type'] !== 'none') : ?>
                                <span class="table__muted">(<?= e($offer['reward_value']) ?>)</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= $view->include('components.badge', [
                                'label' => (bool) $offer['is_active'] ? 'Active' : 'Désactivée',
                                'tone' => (bool) $offer['is_active'] ? 'success' : 'neutral',
                            ]) ?>
                        </td>
                        <td>
                            <a class="button button--ghost button--small" href="/administration/donation/offres/<?= (int) $offer['id'] ?>/modifier">
                                Modifier
                            </a>
                            <form method="post" action="/administration/donation/offres/<?= (int) $offer['id'] ?>/supprimer"
                                  data-confirm="Supprimer cette offre ? Les dons déjà réalisés restent dans l’historique.">
                                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                <button class="button button--ghost button--small" type="submit">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
