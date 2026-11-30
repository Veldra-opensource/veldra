<?php

declare(strict_types=1);

/**
 * Mini-jeux : lobby d'accueil + interfaces de jeu avec animations Canvas.
 *
 * 27 jeux : Pile ou Face, Dés, Roulette, Machine à sous, Mines, Crash,
 * Plinko, Scratch, Blackjack, Wheel, Higher/Lower, Keno, Lucky Boxes,
 * Video Poker, Baccarat, Sic Bo, Dragon Tiger, Limbo, Tower,
 * Dice Over/Under, Pierre-Feuille-Ciseaux, Memory, Bingo, Coin Pusher,
 * Jackpot, Battle, Tournament.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var bool $ouverte
 * @var float $solde
 * @var array<int, array{id: string, name: string, icon: string, description: string, cost: int, category: string}> $jeux
 * @var array<string, string> $categories
 * @var string $csrfToken
 */

$view->extend('layouts.app');

$view->start('styles');
$gamesCssVersion = filemtime(__DIR__ . '/../../public/assets/css/games.css');
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/games.css')) ?>?v=<?= (int) $gamesCssVersion ?>">
<?php
$view->stop();

$view->start('content');

$costs = [];
foreach ($jeux as $jeu) {
    $costs[$jeu['id']] = $jeu['cost'];
}

?>
<?= $view->include('games.partials.header', ['jeux' => $jeux, 'categories' => $categories, 'solde' => $solde]) ?>

<?php if (!$ouverte) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'lock',
        'title' => 'Mini-jeux désactivés',
        'text' => 'Les mini-jeux sont suspendus par le staff.',
    ]) ?>
<?php else : ?>

    <div class="games" data-csrf="<?= e($csrfToken) ?>">
        <?= $view->include('games.partials.lobby', ['jeux' => $jeux, 'categories' => $categories]) ?>

        <?= $view->include('games.partials.panels-luck', ['costs' => $costs, 'csrfToken' => $csrfToken]) ?>
        <?= $view->include('games.partials.panels-table', ['costs' => $costs, 'csrfToken' => $csrfToken]) ?>
        <?= $view->include('games.partials.panels-extra', ['costs' => $costs, 'csrfToken' => $csrfToken]) ?>
    </div>

<?php endif; ?>
<?php $view->stop(); ?>

<?php $view->start('scripts'); ?>
<?php $soundVersion = filemtime(__DIR__ . '/../../public/assets/js/sound.js'); ?>
<script src="/assets/js/sound.js?v=<?= (int) $soundVersion ?>" type="module"></script>
<?php $gamesVersion = filemtime(__DIR__ . '/../../public/assets/js/games.js'); ?>
<script src="/assets/js/games.js?v=<?= (int) $gamesVersion ?>" type="module"></script>
<?php $gamesExtraVersion = filemtime(__DIR__ . '/../../public/assets/js/games-extra.js'); ?>
<script src="/assets/js/games-extra.js?v=<?= (int) $gamesExtraVersion ?>" type="module"></script>
<?php $view->stop(); ?>