<?php

declare(strict_types=1);

/**
 * Panneaux des jeux de hasard simples (pile ou face à carte à gratter).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, int> $costs
 * @var string $csrfToken
 */
?>
<?php // --- Pile ou Face ------------------------------------------------ ?>
<section class="games__panel" data-panel="coinflip" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="coinflip" width="320" height="320"></canvas>
        <p class="games__result" data-result="coinflip"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'coinflip', 'cost' => $costs['coinflip'] ?? 10]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'coinflip']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="coinflip">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="coinflip">
            <div class="games__choices">
                <button class="games__choice-btn" type="submit" name="choice" value="pile" data-choice="pile">
                    <span class="games__coin-mini games__coin-mini--pile">P</span>
                    Pile
                </button>
                <button class="games__choice-btn" type="submit" name="choice" value="face" data-choice="face">
                    <span class="games__coin-mini games__coin-mini--face">F</span>
                    Face
                </button>
            </div>
        </form>
    </div>
</section>

<?php // --- Dés ---------------------------------------------------------- ?>
<section class="games__panel" data-panel="dice" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="dice" width="400" height="260"></canvas>
        <p class="games__result" data-result="dice"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'dice', 'cost' => $costs['dice'] ?? 20]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'dice']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="dice">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="dice">
            <div class="games__dice-picker">
                <?php for ($i = 2; $i <= 12; ++$i) : ?>
                    <button class="games__dice-btn" type="submit" name="choice" value="<?= $i ?>" data-choice="<?= $i ?>"><?= $i ?></button>
                <?php endfor; ?>
            </div>
            <p class="games__hint">Deux dés. Pariez sur la somme. Plus elle est rare, plus elle rapporte : 5,5× pour le 7, jusqu'à 33× pour 2 ou 12.</p>
        </form>
    </div>
</section>

<?php // --- Roulette ----------------------------------------------------- ?>
<section class="games__panel" data-panel="roulette" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="roulette" width="340" height="340"></canvas>
        <p class="games__result" data-result="roulette"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'roulette', 'cost' => $costs['roulette'] ?? 25]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'roulette']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="roulette">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="roulette">
            <div class="games__choices games__choices--roulette">
                <button class="games__choice-btn games__choice--rouge" type="submit" name="choice" value="rouge" data-choice="rouge">Rouge ×1,8</button>
                <button class="games__choice-btn games__choice--vert" type="submit" name="choice" value="vert" data-choice="vert">Vert ×8</button>
                <button class="games__choice-btn games__choice--noir" type="submit" name="choice" value="noir" data-choice="noir">Noir ×1,8</button>
            </div>
            <div class="games__roulette-numbers">
                <p class="games__roulette-numbers-label">Parier sur un numéro — gain ×35</p>
                <div class="games__roulette-grid">
                    <button class="games__roulette-num games__roulette-num--vert" type="submit" name="choice" value="num:0" data-choice="num:0">0</button>
                    <?php for ($n = 1; $n <= 36; $n++): ?>
                        <?php
                            $reds = [1, 3, 5, 7, 9, 12, 14, 16, 18, 19, 21, 23, 25, 27, 30, 32, 34, 36];
                            $numClass = in_array($n, $reds, true) ? 'rouge' : 'noir';
                        ?>
                        <button class="games__roulette-num games__roulette-num--<?= e($numClass) ?>" type="submit" name="choice" value="num:<?= e($n) ?>" data-choice="num:<?= e($n) ?>"><?= e($n) ?></button>
                    <?php endfor; ?>
                </div>
            </div>
        </form>
    </div>
</section>

<?php // --- Machine à sous ---------------------------------------------- ?>
<section class="games__panel" data-panel="slots" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="slots" width="340" height="220"></canvas>
        <p class="games__result" data-result="slots"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'slots', 'cost' => $costs['slots'] ?? 15]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'slots']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="slots">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="slots">
            <button class="button button--primary games__pull" type="submit" data-pull>Tirer (<?= e($costs['slots'] ?? 15) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Mines -------------------------------------------------------- ?>
<section class="games__panel" data-panel="mines" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="mines" width="360" height="360"></canvas>
        <p class="games__result" data-result="mines"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'mines', 'cost' => $costs['mines'] ?? 30]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'mines']) ?>
    <div class="games__controls">
        <!-- Phase 1 : sélection du niveau -->
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="mines" data-mines-phase="start">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="mines">
            <div class="games__mines-levels">
                <button class="games__mines-level" type="submit" name="choice" value="1" data-mines-level="1">
                    <span class="games__mines-level-name">Facile</span>
                    <span class="games__mines-level-info">5×5 · 3 mines</span>
                    <span class="games__mines-level-mult">×1,12 / case</span>
                </button>
                <button class="games__mines-level" type="submit" name="choice" value="2" data-mines-level="2">
                    <span class="games__mines-level-name">Moyen</span>
                    <span class="games__mines-level-info">6×6 · 6 mines</span>
                    <span class="games__mines-level-mult">×1,15 / case</span>
                </button>
                <button class="games__mines-level" type="submit" name="choice" value="3" data-mines-level="3">
                    <span class="games__mines-level-name">Difficile</span>
                    <span class="games__mines-level-info">7×7 · 10 mines</span>
                    <span class="games__mines-level-mult">×1,20 / case</span>
                </button>
            </div>
        </form>
        <!-- Phase 2 : partie en cours (cash-out) -->
        <div class="games__mines-play" data-mines-phase="play" hidden>
            <div class="games__mines-info">
                <span class="games__mines-multiplier" data-mines-multiplier>×1,00</span>
                <span class="games__mines-safe" data-mines-safe>0 case(s) sûre(s)</span>
            </div>
            <button class="button button--primary" type="button" data-mines-cashout>Encaisser</button>
            <button class="button button--secondary" type="button" data-mines-restart>Nouvelle partie</button>
        </div>
    </div>
</section>

<?php // --- Crash -------------------------------------------------------- ?>
<section class="games__panel" data-panel="crash" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="crash" width="400" height="280"></canvas>
        <p class="games__result" data-result="crash"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'crash', 'cost' => $costs['crash'] ?? 20]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'crash']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="crash">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="crash">
            <div class="games__number-picker">
                <label for="crash-choice">Multiplicateur cible</label>
                <input class="games__number-input" id="crash-choice" type="range" min="1.5" max="10" step="0.5" value="2" name="choice" data-choice-input="crash">
                <span class="games__number-display" data-choice-display="crash">×2</span>
            </div>
            <button class="button button--primary" type="submit">Lancer (<?= e($costs['crash'] ?? 20) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Plinko ------------------------------------------------------- ?>
<section class="games__panel" data-panel="plinko" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="plinko" width="280" height="360"></canvas>
        <p class="games__result" data-result="plinko"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'plinko', 'cost' => $costs['plinko'] ?? 15]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'plinko']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="plinko">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="plinko">
            <button class="button button--primary" type="submit">Lâcher la bille (<?= e($costs['plinko'] ?? 15) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Scratch Card ------------------------------------------------- ?>
<section class="games__panel" data-panel="scratch" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="scratch" width="300" height="300"></canvas>
        <p class="games__result" data-result="scratch"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'scratch', 'cost' => $costs['scratch'] ?? 20]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'scratch']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="scratch">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="scratch">
            <button class="button button--primary" type="submit">Gratter (<?= e($costs['scratch'] ?? 20) ?> pts)</button>
        </form>
    </div>
</section>

