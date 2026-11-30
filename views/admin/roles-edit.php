<?php

declare(strict_types=1);

/**
 * Permissions d'un rôle.
 *
 * Un rôle à la fois : la matrice complète fait plusieurs centaines de cases,
 * et un formulaire de cette taille ne se relit pas avant d'être envoyé.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $role
 * @var array<string, array<int, array<string, mixed>>> $parModule
 * @var array<string, int> $accordees
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$surMesure = (int) ($role['permissions_customised'] ?? 0) === 1;
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Permissions — <?= e($role['display_name']) ?></h1>
        <p class="page__subtitle">
            <a class="page__back" href="/administration/roles">&larr; Toute la matrice</a>
        </p>
    </div>
</header>

<div class="alert alert--<?= $surMesure ? 'warning' : 'info' ?>" role="alert">
    <?php if ($surMesure) : ?>
        <p>
            <strong>Ce rôle est réglé à la main.</strong> Il ne suit plus la
            matrice décrite dans le code : un déploiement des permissions ne le
            modifiera pas.
        </p>

        <form class="diagnostic__actions" method="post"
              action="/administration/roles/<?= e($role['name']) ?>/reinitialiser"
              data-confirm="Rendre ce rôle au code ? Vos réglages seront remplacés au prochain déploiement des permissions.">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <button class="button button--ghost button--small" type="submit">
                Le rendre au code
            </button>
        </form>
    <?php else : ?>
        <p>
            Ce rôle suit la matrice décrite dans le code. <strong>Dès que vous
            enregistrez ici</strong>, il devient le vôtre : le code ne le
            modifiera plus, y compris pour les permissions ajoutées plus tard.
        </p>
    <?php endif; ?>
</div>

<form class="form" method="post" action="/administration/roles/<?= e($role['name']) ?>">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <?php foreach ($parModule as $module => $permissions) : ?>
        <section class="card settings__card">
            <h3 class="settings__section"><?= e(ucfirst($module)) ?></h3>

            <?php foreach ($permissions as $permission) : ?>
                <?php $nom = (string) $permission['name']; ?>
                <label class="field field--checkbox settings__toggle">
                    <input
                        class="field__checkbox"
                        type="checkbox"
                        name="permissions[<?= e($nom) ?>]"
                        value="1"
                        <?= isset($accordees[$nom]) ? 'checked' : '' ?>
                    >
                    <span>
                        <span class="field__label"><?= e($permission['description'] ?: $nom) ?></span>
                        <span class="field__hint"><code><?= e($nom) ?></code></span>
                    </span>
                </label>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <div class="form-actions">
        <button class="button button--primary" type="submit">Enregistrer</button>
        <a class="button button--ghost" href="/administration/roles">Annuler</a>
    </div>
</form>
<?php $view->stop(); ?>
