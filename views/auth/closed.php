<?php

declare(strict_types=1);

/**
 * Inscriptions fermées.
 *
 * Une page franche plutôt qu'un formulaire qui refuse à l'envoi : on ne fait
 * pas remplir trois champs à quelqu'un pour lui annoncer ensuite que la porte
 * était close.
 *
 * @var AtlasTorrent\Core\View\View $view
 */

$view->extend('layouts.auth');
$view->start('content');
?>
<h1 class="auth__title">Inscriptions fermées</h1>

<p class="auth__intro">
    <?= e($siteName ?? 'Veldra') ?> n’accepte pas de nouveaux comptes pour
    le moment. Elles rouvriront — revenez plus tard.
</p>

<div class="auth__footer">
    <a class="button button--primary" href="/connexion">Retour à la connexion</a>
</div>
<?php $view->stop(); ?>
