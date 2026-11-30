<?php

declare(strict_types=1);

/**
 * Page 404 : décor animé.
 *
 * Un grand « 404 » brouillé (effet de signal perdu), un essaim de particules
 * en canvas et, en arrière-plan, un dragon qui ondule sans fin (le tout animé
 * par error-404.js).
 * Aucune couleur en dur (tokens uniquement) ; la préférence de mouvement
 * réduit fige le décor et pose le dragon immobile.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var int $status
 * @var string $message
 * @var string|null $trace
 */

$view->share('hideBackdropDragon', true);
$view->extend('layouts.app');
$view->start('content');
?>
<section class="notfound">
    <canvas class="notfound__canvas" data-error-canvas aria-hidden="true"></canvas>

    <?= $view->include('partials.dragon') ?>

    <div class="notfound__content">
        <p class="notfound__code" data-text="404" aria-hidden="true">404</p>
        <h1 class="notfound__title"><?= e($message) ?></h1>
        <p class="notfound__hint">Ce torrent a disparu de l'essaim — plus aucun seed ne le partage, ou il n'a jamais été annoncé.</p>
        <p class="notfound__search" role="status">
            <span>Recherche de seeders</span>
            <span class="notfound__ellipsis" aria-hidden="true"><i>.</i><i>.</i><i>.</i></span>
        </p>
        <div class="notfound__actions">
            <a class="button button--primary" href="/">Retour à l'accueil</a>
            <a class="button button--ghost" href="/torrents">Parcourir le catalogue</a>
        </div>
    </div>
</section>
<?php $view->stop(); ?>

<?php $view->start('scripts'); ?>
<script src="/assets/js/error-404.js" type="module"></script>
<script src="/assets/js/dragon.js" type="module"></script>
<?php $view->stop(); ?>
