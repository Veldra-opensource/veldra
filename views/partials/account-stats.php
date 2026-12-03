<?php

declare(strict_types=1);

/**
 * Ratio et points bonus, en un coup d'œil, à côté du compte.
 *
 * Quelques chiffres seulement : le détail reste sur les pages Ratio et
 * Récompenses, vers lesquelles chaque pastille mène. Les valeurs viennent de
 * l'utilisateur déjà chargé pour la page, sans requête de plus.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var AtlasTorrent\Models\User $user
 */

use AtlasTorrent\Models\User;

$ratio = $user->ratio();

// Même lecture que le tableau de bord : un compte neuf n'est pas un mauvais
// partageur, il reste neutre.
$ratioState = match (true) {
    $ratio === null => 'neutre',
    $ratio >= User::RATIO_GOOD => 'bon',
    $ratio >= User::RATIO_FAIR => 'moyen',
    default => 'faible',
};
// Upload effectif, comme le ratio : l'upload acheté avec les points compte.
// Virgule décimale, comme le ratio affiché juste à côté.
$uploadDisplay = str_replace('.', ',', format_bytes($user->effectiveUpload(), 1));
$downloadDisplay = str_replace('.', ',', format_bytes($user->downloaded, 1));
$ratioDisplay = number_format($ratio ?? 0.0, 2, ',', ' ');
$pointsFull = number_format(floor($user->bonusPoints), 0, ',', ' ');
// Au-delà de six chiffres, la pastille déborderait sur un téléphone : le
// chiffre exact reste dans l'infobulle.
$pointsDisplay = $user->bonusPoints >= 100_000
    ? number_format(floor($user->bonusPoints / 1000), 0, ',', ' ') . ' k'
    : $pointsFull;
?>
<div class="account-stats">
    <a class="account-stats__item account-stats__item--transfer" href="/ratio"
       title="Envoyé (upload)" aria-label="Upload : <?= e($uploadDisplay) ?>">
        <?= $view->include('components.icon', ['name' => 'upload', 'class' => 'account-stats__icon']) ?>
        <span class="account-stats__value"><?= e($uploadDisplay) ?></span>
    </a>

    <a class="account-stats__item account-stats__item--transfer" href="/ratio"
       title="Reçu (download)" aria-label="Download : <?= e($downloadDisplay) ?>">
        <?= $view->include('components.icon', ['name' => 'download', 'class' => 'account-stats__icon']) ?>
        <span class="account-stats__value"><?= e($downloadDisplay) ?></span>
    </a>

    <a class="account-stats__item account-stats__item--<?= e($ratioState) ?>" href="/ratio"
       title="Votre ratio" aria-label="Ratio : <?= e($ratioDisplay) ?>">
        <?= $view->include('components.icon', ['name' => 'ratio', 'class' => 'account-stats__icon']) ?>
        <span class="account-stats__label">Ratio</span>
        <span class="account-stats__value"><?= e($ratioDisplay) ?></span>
    </a>

    <a class="account-stats__item account-stats__item--points" href="/recompenses"
       title="Vos points bonus : <?= e($pointsFull) ?>" aria-label="Points bonus : <?= e($pointsFull) ?>">
        <?= $view->include('components.icon', ['name' => 'coins', 'class' => 'account-stats__icon']) ?>
        <span class="account-stats__value"><?= e($pointsDisplay) ?></span>
        <span class="account-stats__label">pts</span>
    </a>
</div>
