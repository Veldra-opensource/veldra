<?php

declare(strict_types=1);

/**
 * @var AtlasTorrent\Core\View\View $view
 * @var int $status
 * @var string $message
 * @var string|null $trace
 * @var bool $hideStatus
 */

$hideStatus ??= false;

$view->extend('layouts.app');
$view->start('content');
?>
<section class="error">
    <?php if (!$hideStatus) : ?>
        <p class="error__status"><?= e($status) ?></p>
    <?php endif; ?>
    <h1 class="error__title"><?= e($message) ?></h1>
    <a class="button button--primary" href="/">Retour à l'accueil</a>

    <?php if ($trace !== null) : ?>
        <pre class="error__trace"><?= e($trace) ?></pre>
    <?php endif; ?>
</section>
<?php $view->stop(); ?>
