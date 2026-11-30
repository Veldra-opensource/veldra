<?php

declare(strict_types=1);

/**
 * Outils de maintenance.
 *
 * Chaque action est tracée : les boutons sont volontairement explicites, et
 * les actions destructrices demandent confirmation.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var bool $maintenance
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Maintenance</h1>
        <p class="page__subtitle">Actions d'exploitation, toutes tracées dans le journal.</p>
    </div>
</header>

<section class="card">
    <h3 class="settings__section">Mode maintenance</h3>
    <p class="muted">
        <?= $maintenance
            ? 'Le site est actuellement hors ligne pour le public.'
            : 'Le site est accessible normalement.' ?>
    </p>

    <form class="form" method="post" action="/administration/maintenance/action">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

        <?php if ($maintenance) : ?>
            <button class="button button--primary" type="submit" name="action" value="maintenance_off">
                Lever le mode maintenance
            </button>
        <?php else : ?>
            <button class="button button--danger" type="submit" name="action" value="maintenance_on"
                    data-confirm="Mettre le site hors ligne pour le public ?">
                Activer le mode maintenance
            </button>
        <?php endif; ?>
    </form>
</section>

<section class="card">
    <h3 class="settings__section">Cache</h3>
    <p class="muted">Purger le cache applicatif : permissions, paramètres résolus, données temporaires.</p>

    <form class="form" method="post" action="/administration/maintenance/action">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <button class="button button--ghost" type="submit" name="action" value="clear_cache"
                data-confirm="Purger tout le cache ?">
            Purger le cache
        </button>
    </form>
</section>

<section class="card">
    <h3 class="settings__section">Compteurs du forum</h3>
    <p class="muted">
        Resynchronise les compteurs dénormalisés (messages par sujet, sujets par
        forum) après une intervention directe en base. Idempotent.
    </p>

    <form class="form" method="post" action="/administration/maintenance/action">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <button class="button button--ghost" type="submit" name="action" value="rebuild_counters"
                data-confirm="Resynchroniser les compteurs du forum ?">
            Resynchroniser les compteurs
        </button>
    </form>
</section>
<?php $view->stop(); ?>
