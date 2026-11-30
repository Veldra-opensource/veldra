<?php

declare(strict_types=1);

/**
 * Page d'erreur générique.
 *
 * L'aperçu de l'exception n'est affiché qu'en mode debug, et sans chemins
 * absolus (préfixe remplacé par `{APP}`) : en production, aucun chemin
 * serveur ni détail interne ne doit fuiter (SECURITY.md).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var int $status
 * @var string $message
 * @var string|null $trace
 */

$view->extend('layouts.app');
$view->start('content');
?>
<section class="error">
    <p class="error__status"><?= e($status) ?></p>
    <h1 class="error__title"><?= e($message) ?></h1>
    <a class="button button--primary" href="/">Retour à l'accueil</a>

    <?php if ($trace !== null) : ?>
        <pre class="error__trace"><?= e($trace) ?></pre>
    <?php endif; ?>
</section>
<?php $view->stop(); ?>
