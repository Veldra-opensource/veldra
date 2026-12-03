<?php

declare(strict_types=1);

/**
 * Fin du parcours « Se connecter avec Veldra ».
 *
 * L'application lit elle-même le résultat dans l'adresse de cette page : rien
 * à copier, rien à coller.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var bool $granted
 */

$view->extend('layouts.auth');
$view->start('content');
?>
<section class="auth-card">
    <?php if ($granted) : ?>
        <h1 class="auth-card__title">C’est fait</h1>
        <p class="auth-card__subtitle">
            L’application termine la connexion d’elle-même. Vous pouvez y retourner.
        </p>
    <?php else : ?>
        <h1 class="auth-card__title">Autorisation refusée</h1>
        <p class="auth-card__subtitle">
            Aucun jeton n’a été créé. Vous pouvez toujours coller un jeton à la main
            dans l’application.
        </p>
    <?php endif; ?>

    <div class="auth-card__footer">
        <a href="/parametres/acces">Gérer mes jetons d’API</a>
    </div>
</section>
<?php $view->stop(); ?>
