<?php

declare(strict_types=1);

/**
 * Message flash de la requête précédente.
 *
 * @var array{type: string, message: string}|null $alert
 */

if (!isset($alert) || !is_array($alert)) {
    return;
}

$type = in_array($alert['type'] ?? '', ['success', 'info', 'warning', 'danger'], true)
    ? $alert['type']
    : 'info';
?>
<div class="alert alert--<?= e($type) ?>" role="alert">
    <?= e($alert['message'] ?? '') ?>
</div>
