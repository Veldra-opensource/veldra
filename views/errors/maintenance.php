<?php

declare(strict_types=1);

/**
 * Page de maintenance (HTTP 503).
 *
 * Le site est momentanément indisponible pour le public. Les administrateurs
 * gardent l'accès et peuvent lever le mode depuis le panneau de maintenance.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $title
 */

$view->extend('layouts.app');
$view->start('content');
?>
<section class="error">
    <p class="error__status">503</p>
    <h1 class="error__title">Maintenance en cours</h1>
    <p class="error__text">
        Le site est momentanément indisponible pour maintenance.
        Il sera de retour très prochainement.
    </p>
    <form method="post" action="/connexion/deconnexion">
        <input type="hidden" name="_token" value="<?= e($csrfToken ?? '') ?>">
        <button class="button button--ghost" type="submit">Se déconnecter</button>
    </form>
</section>
<?php $view->stop(); ?>
