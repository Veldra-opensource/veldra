<?php

declare(strict_types=1);

/**
 * Dons crypto/virement en attente de validation humaine.
 *
 * Aucune décision automatique n'est possible pour ces deux moyens — c'est le
 * webhook Stripe qui tranche seul pour la carte. Ici, un membre du staff
 * vérifie la preuve fournie et valide ou rejette.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{items: array<int, array<string, mixed>>, total: int, pages: int} $queue
 * @var int $page
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$items = $queue['items'];
$methodeLabels = ['card' => 'Carte', 'crypto' => 'Cryptomonnaie', 'bank' => 'Virement'];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Dons en attente</h1>
        <p class="page__subtitle">
            <?= e($queue['total']) ?> don(s) crypto/virement en attente de validation.
        </p>
    </div>
</header>

<?php if ($items === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'check',
        'title' => 'Aucun don en attente',
        'text' => 'Tous les dons déclarés ont été traités.',
    ]) ?>
<?php else : ?>
    <section class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th scope="col">Membre</th>
                    <th scope="col">Offre</th>
                    <th scope="col">Montant</th>
                    <th scope="col">Moyen</th>
                    <th scope="col">Déclaré</th>
                    <th scope="col"></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $don) : ?>
                    <tr>
                        <td><?= e($don['username']) ?></td>
                        <td><?= e($don['offer_name'] ?? '—') ?></td>
                        <td><?= e(number_format((int) $don['amount_cents'] / 100, 2, ',', ' ')) ?> <?= e($don['currency']) ?></td>
                        <td><?= e($methodeLabels[$don['method']] ?? $don['method']) ?></td>
                        <td><?= e(relative_time((string) $don['created_at'])) ?></td>
                        <td>
                            <form method="post" action="/moderation/dons/<?= (int) $don['id'] ?>/approuver"
                                  data-confirm="Confirmer avoir reçu ce don ? L'avantage est accordé immédiatement.">
                                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                <button class="button button--primary button--small" type="submit">Valider</button>
                            </form>
                            <form method="post" action="/moderation/dons/<?= (int) $don['id'] ?>/refuser">
                                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                <input type="text" name="reason" placeholder="Motif du rejet (optionnel)" class="field__input">
                                <button class="button button--ghost button--small" type="submit">Rejeter</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?= $view->include('components.pagination', [
        'url' => '/moderation/dons',
        'query' => [],
        'page' => $page,
        'pages' => $queue['pages'],
    ]) ?>
<?php endif; ?>
<?php $view->stop(); ?>
