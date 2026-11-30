<?php

declare(strict_types=1);

/**
 * Panneaux des jeux à progression et d'arcade (tower à tournoi).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, int> $costs
 * @var string $csrfToken
 */
?>
<?php // --- Tower ---------------------------------------------------------- ?>
<section class="games__panel" data-panel="tower" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="tower" width="360" height="400"></canvas>
        <p class="games__result" data-result="tower"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'tower', 'cost' => $costs['tower'] ?? 25]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'tower']) ?>
    <div class="games__controls">
        <!-- Phase 1 : sélection du niveau -->
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="tower" data-tower-phase="start">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="tower">
            <div class="games__tower-levels">
                <button class="games__tower-level" type="submit" name="choice" value="1" data-tower-level="1">
                    <span class="games__tower-level-name">Facile</span>
                    <span class="games__tower-level-info">3 tuiles · 1 piège</span>
                    <span class="games__tower-level-mult">×1,25 / étage</span>
                </button>
                <button class="games__tower-level" type="submit" name="choice" value="2" data-tower-level="2">
                    <span class="games__tower-level-name">Moyen</span>
                    <span class="games__tower-level-info">4 tuiles · 2 pièges</span>
                    <span class="games__tower-level-mult">×1,40 / étage</span>
                </button>
                <button class="games__tower-level" type="submit" name="choice" value="3" data-tower-level="3">
                    <span class="games__tower-level-name">Difficile</span>
                    <span class="games__tower-level-info">5 tuiles · 3 pièges</span>
                    <span class="games__tower-level-mult">×1,60 / étage</span>
                </button>
            </div>
        </form>
        <!-- Phase 2 : partie en cours (cash-out) -->
        <div class="games__tower-play" data-tower-phase="play" hidden>
            <div class="games__tower-info">
                <span class="games__tower-multiplier" data-tower-multiplier>×1,00</span>
                <span class="games__tower-floor" data-tower-floor>Étage 0/8</span>
            </div>
            <button class="button button--primary" type="button" data-tower-cashout>Encaisser</button>
            <button class="button button--secondary" type="button" data-tower-restart>Nouvelle partie</button>
        </div>
    </div>
</section>

<?php // --- Dice Over/Under ----------------------------------------------- ?>
<section class="games__panel" data-panel="dice_ou" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="dice_ou" width="360" height="200"></canvas>
        <p class="games__result" data-result="dice_ou"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'dice_ou', 'cost' => $costs['dice_ou'] ?? 10]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'dice_ou']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="dice_ou">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="dice_ou">
            <div class="games__choices">
                <button class="games__choice-btn" type="submit" name="choice" value="under:50" data-choice="under:50">Moins de 50 ×2</button>
                <button class="games__choice-btn" type="submit" name="choice" value="over:50" data-choice="over:50">Plus de 50 ×2</button>
            </div>
            <div class="games__diceou-picker">
                <p class="games__diceou-label">Ou choisissez un seuil personnalisé (2 à 98)</p>
                <div class="games__diceou-row">
                    <input class="games__number-input games__number-input--text" id="diceou-choice" type="number" min="2" max="98" value="50" placeholder="Seuil">
                    <div class="games__diceou-btns">
                        <button class="games__choice-btn games__choice-btn--small" type="submit" name="choice" value="under:50" data-diceou-submit="under">Moins</button>
                        <button class="games__choice-btn games__choice-btn--small" type="submit" name="choice" value="over:50" data-diceou-submit="over">Plus</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</section>

<?php // --- Pierre-Feuille-Ciseaux ---------------------------------------- ?>
<section class="games__panel" data-panel="rps" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="rps" width="340" height="240"></canvas>
        <p class="games__result" data-result="rps"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'rps', 'cost' => $costs['rps'] ?? 10]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'rps']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="rps">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="rps">
            <div class="games__choices">
                <button class="games__choice-btn" type="submit" name="choice" value="pierre" data-choice="pierre">✊ Pierre</button>
                <button class="games__choice-btn" type="submit" name="choice" value="feuille" data-choice="feuille">✋ Feuille</button>
                <button class="games__choice-btn" type="submit" name="choice" value="ciseaux" data-choice="ciseaux">✌️ Ciseaux</button>
            </div>
        </form>
    </div>
</section>

<?php // --- Memory ---------------------------------------------------------- ?>
<section class="games__panel" data-panel="memory" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="memory" width="360" height="300"></canvas>
        <p class="games__result" data-result="memory"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'memory', 'cost' => $costs['memory'] ?? 20]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'memory']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="memory">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="memory">
            <button class="button button--primary" type="submit">Mélanger et jouer (<?= e($costs['memory'] ?? 20) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Bingo ------------------------------------------------------------ ?>
<section class="games__panel" data-panel="bingo" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="bingo" width="300" height="300"></canvas>
        <p class="games__result" data-result="bingo"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'bingo', 'cost' => $costs['bingo'] ?? 20]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'bingo']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="bingo">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="bingo">
            <button class="button button--primary" type="submit">Tirer les numéros (<?= e($costs['bingo'] ?? 20) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Coin Pusher ------------------------------------------------------ ?>
<section class="games__panel" data-panel="coin_pusher" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="coin_pusher" width="360" height="240"></canvas>
        <p class="games__result" data-result="coin_pusher"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'coin_pusher', 'cost' => $costs['coin_pusher'] ?? 15]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'coin_pusher']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="coin_pusher">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="coin_pusher">
            <button class="button button--primary" type="submit">Lâcher les pièces (<?= e($costs['coin_pusher'] ?? 15) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Jackpot ----------------------------------------------------------- ?>
<section class="games__panel" data-panel="jackpot" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="jackpot" width="340" height="260"></canvas>
        <p class="games__result" data-result="jackpot"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'jackpot', 'cost' => $costs['jackpot'] ?? 50]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'jackpot']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="jackpot">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="jackpot">
            <button class="button button--primary" type="submit">Tenter le pot (<?= e($costs['jackpot'] ?? 50) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Battle ------------------------------------------------------------- ?>
<section class="games__panel" data-panel="battle" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="battle" width="340" height="220"></canvas>
        <p class="games__result" data-result="battle"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'battle', 'cost' => $costs['battle'] ?? 30]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'battle']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="battle">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="battle">
            <button class="button button--primary" type="submit">Lancer le dé (<?= e($costs['battle'] ?? 30) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Tournament ---------------------------------------------------------- ?>
<section class="games__panel" data-panel="tournament" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="tournament" width="340" height="160"></canvas>
        <p class="games__result" data-result="tournament"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'tournament', 'cost' => $costs['tournament'] ?? 100]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'tournament']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="tournament">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="tournament">
            <button class="button button--primary" type="submit">Participer (<?= e($costs['tournament'] ?? 100) ?> pts)</button>
        </form>
    </div>
</section>
