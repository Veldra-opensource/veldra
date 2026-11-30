<?php

declare(strict_types=1);

/**
 * Avatar, ou initiale à défaut.
 *
 * @var string $username
 * @var string|null $path
 * @var string|null $size lg | xl
 */

$path ??= null;
$size ??= null;
$classes = 'avatar' . ($size !== null ? ' avatar--' . $size : '');
?>
<?php if ($path !== null) : ?>
    <img class="<?= e($classes) ?>" src="<?= e($path) ?>" alt="">
<?php else : ?>
    <span class="<?= e($classes) ?>" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($username, 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
<?php endif; ?>
