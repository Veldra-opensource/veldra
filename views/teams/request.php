<?php

declare(strict_types=1);

/**
 * Demande de création de team par un membre.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $csrfToken
 * @var array<string, mixed>|null $pending
 * @var array<int, array<string, mixed>> $history
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Demander une team</h1>
        <p class="page__subtitle">
            Vous menez une team de release ? Faites-la ouvrir sur le site : vous en
            deviendrez le responsable et choisirez qui la rejoint.
        </p>
    </div>
</header>

<?php if ($pending !== null) : ?>
    <article class="card team-request">
        <header class="queue__head">
            <div>
                <h2 class="queue__title"><?= e($pending['name']) ?></h2>
                <p class="queue__meta">Demande envoyée <?= e(relative_time((string) $pending['created_at'])) ?> · en attente du staff</p>
            </div>
            <span class="badge badge--neutral">En attente</span>
        </header>

        <p class="team-request__text"><?= e($pending['proof']) ?></p>

        <div class="queue__actions">
            <form method="post" action="/teams/demande/<?= (int) $pending['id'] ?>/retirer">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                <button class="button button--ghost button--small" type="submit">Retirer ma demande</button>
            </form>
        </div>
    </article>
<?php else : ?>
    <div class="alert alert--info" role="status">
        <span>
            Le staff vérifie que la team est bien la vôtre avant de l'ouvrir : on ne
            prend pas le nom d'une team qui existe ailleurs. Donnez-lui de quoi
            juger : liens vers vos releases (pages de torrents, NFO), votre profil
            de membre de la team sur d'autres trackers, son site ou son salon, et
            quelques phrases sur votre rôle.
        </span>
    </div>

    <form class="form form--narrow" method="post" action="/teams/demande" novalidate>
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

        <?= $view->include('components.field', [
            'name' => 'name',
            'label' => 'Nom de la team',
            'required' => true,
            'attributes' => ['maxlength' => 64, 'autocomplete' => 'off'],
            'hint' => 'Tel qu\'il apparaît dans vos noms de release.',
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'proof',
            'label' => 'Preuves que la team est la vôtre',
            'type' => 'textarea',
            'rows' => 7,
            'required' => true,
            'attributes' => ['maxlength' => 4000],
            'hint' => 'Liens et explication, lus uniquement par le staff.',
        ]) ?>

        <?= $view->include('components.field', [
            'name' => 'description',
            'label' => 'Présentation',
            'type' => 'textarea',
            'rows' => 4,
            'attributes' => ['maxlength' => 2000],
            'hint' => 'Affichée publiquement sur la fiche de la team. Modifiable ensuite.',
        ]) ?>

        <?= $view->include('components.color-sync', [
            'name' => 'color',
            'label' => 'Couleur de la team',
            'hint' => 'Facultatif. Modifiable ensuite, avec l\'animation du marqueur.',
        ]) ?>

        <div class="form__actions">
            <a class="button button--ghost" href="/teams">Annuler</a>
            <button class="button button--primary" type="submit">Envoyer la demande</button>
        </div>
    </form>
<?php endif; ?>

<?php if ($history !== []) : ?>
    <section class="card team-request__history">
        <header class="card__header">
            <h2 class="card__title">Vos demandes précédentes</h2>
        </header>

        <ul class="member-list">
            <?php foreach ($history as $item) : ?>
                <li>
                    <p class="member__name">
                        <?php if ($item['status'] === 'accepted' && $item['team_slug'] !== null) : ?>
                            <a href="/teams/<?= e($item['team_slug']) ?>"><?= e($item['name']) ?></a>
                            <span class="badge badge--success">Acceptée</span>
                        <?php elseif ($item['status'] === 'accepted') : ?>
                            <?= e($item['name']) ?>
                            <span class="badge badge--success">Acceptée</span>
                        <?php else : ?>
                            <?= e($item['name']) ?>
                            <span class="badge badge--danger">Refusée</span>
                        <?php endif; ?>
                    </p>
                    <p class="member__meta">
                        <?= e(short_date($item['reviewed_at'] ?? null)) ?>
                        <?php if ($item['refusal_reason'] !== null) : ?>
                            · Motif : <?= e($item['refusal_reason']) ?>
                        <?php endif; ?>
                    </p>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
