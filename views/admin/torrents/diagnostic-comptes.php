<?php

declare(strict_types=1);

/**
 * Concordance des comptes entre le site et le tracker.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{tracker_ok: bool, total: int, connus: int, manquants: list<array{id: int, username: string}>} $audit
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Comptes et tracker</h1>
        <p class="page__subtitle">
            Un compte que le tracker ne connaît pas ne peut plus rien annoncer :
            son client reçoit « passkey inconnue » et son ratio se fige.
        </p>
    </div>

    <a class="button button--secondary button--small" href="/administration/diagnostic/catalogue">
        Santé du catalogue
    </a>
</header>

<?php if (!$audit['tracker_ok']) : ?>
    <div class="alert alert--warning" role="alert">
        <p>
            <strong>Le tracker ne répond pas.</strong> Impossible de savoir
            quels comptes il connaît.
        </p>
        <p>
            Aucun membre n'est donc signalé comme manquant : ce serait confondre
            une panne réseau avec une base vide, et envoyer réparer
            <?= e(number_format($audit['total'], 0, ',', ' ')) ?> comptes qui
            n'ont peut-être rien.
        </p>
    </div>
<?php else : ?>
    <div class="stats-grid">
        <?= $view->include('components.stat-card', [
            'icon' => 'users',
            'label' => 'Comptes du site',
            'value' => number_format($audit['total'], 0, ',', ' '),
            'hint' => 'tous statuts confondus',
        ]) ?>
        <?= $view->include('components.stat-card', [
            'icon' => 'check',
            'label' => 'Reconnus par le tracker',
            'value' => number_format($audit['connus'], 0, ',', ' '),
            'tone' => 'success',
            'hint' => 'peuvent annoncer',
        ]) ?>
        <?= $view->include('components.stat-card', [
            'icon' => 'alert',
            'label' => 'Manquants',
            'value' => number_format(count($audit['manquants']), 0, ',', ' '),
            'tone' => count($audit['manquants']) > 0 ? 'danger' : 'success',
            'hint' => 'aucune annonce possible',
        ]) ?>
    </div>

    <?php if ($audit['manquants'] === []) : ?>
        <?= $view->include('components.empty', [
            'icon' => 'check',
            'title' => 'Les deux bases concordent',
            'text' => 'Tous les comptes du site sont connus du tracker.',
        ]) ?>
    <?php else : ?>
        <section class="card">
            <header class="card__header">
                <h2 class="card__title">Comptes absents du tracker</h2>
                <p class="card__subtitle">
                    Les comptes ne sont poussés qu'à l'inscription : une base de
                    tracker perdue ou repartie de zéro laisse tout le monde
                    dehors, sans que rien ne l'annonce.
                </p>
            </header>

            <div class="table">
                <table>
                    <thead>
                    <tr>
                        <th>Membre</th>
                        <th>Identifiant</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($audit['manquants'] as $membre) : ?>
                        <tr>
                            <td>
                                <a href="/administration/utilisateurs/<?= e($membre['id']) ?>">
                                    <?= e($membre['username']) ?>
                                </a>
                            </td>
                            <td class="muted">n° <?= e($membre['id']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>

<section class="card">
    <header class="card__header">
        <h2 class="card__title">Rattrapage complet</h2>
        <p class="card__subtitle">
            Repousse tous les comptes et tous les torrents en ligne au tracker.
            L'opération est rejouable sans risque : ce sont des mises à jour,
            pas des créations en double.
        </p>
    </header>

    <form class="diagnostic__actions" method="post" action="/administration/diagnostic/comptes/resynchroniser">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <button class="button button--primary" type="submit">
            Tout resynchroniser
        </button>
    </form>
</section>
<?php $view->stop(); ?>
