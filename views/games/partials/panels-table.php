<?php

declare(strict_types=1);

/**
 * Panneaux des jeux de table et de cartes (blackjack à limbo).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, int> $costs
 * @var string $csrfToken
 */
?>
<?php // --- Blackjack ---------------------------------------------------- ?>
<section class="games__panel" data-panel="blackjack" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="blackjack" width="400" height="280"></canvas>
        <p class="games__result" data-result="blackjack"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'blackjack', 'cost' => $costs['blackjack'] ?? 30]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'blackjack']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="blackjack">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="blackjack">
            <div class="games__choices">
                <button class="games__choice-btn" type="submit" name="choice" value="stand" data-choice="stand">Rester</button>
                <button class="games__choice-btn" type="submit" name="choice" value="hit" data-choice="hit">Tirer</button>
            </div>
        </form>
    </div>
</section>

<?php // --- Wheel of Fortune -------------------------------------------- ?>
<section class="games__panel" data-panel="wheel" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="wheel" width="320" height="320"></canvas>
        <p class="games__result" data-result="wheel"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'wheel', 'cost' => $costs['wheel'] ?? 25]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'wheel']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="wheel">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="wheel">
            <button class="button button--primary" type="submit">Tourner (<?= e($costs['wheel'] ?? 25) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Higher / Lower ----------------------------------------------- ?>
<section class="games__panel" data-panel="higher_lower" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="higher_lower" width="300" height="200"></canvas>
        <p class="games__result" data-result="higher_lower"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'higher_lower', 'cost' => $costs['higher_lower'] ?? 15]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'higher_lower']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="higher_lower">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="higher_lower">
            <div class="games__choices">
                <button class="games__choice-btn" type="submit" name="choice" value="lower" data-choice="lower">Plus bas</button>
                <button class="games__choice-btn" type="submit" name="choice" value="higher" data-choice="higher">Plus haut</button>
            </div>
        </form>
    </div>
</section>

<?php // --- Keno --------------------------------------------------------- ?>
<section class="games__panel" data-panel="keno" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="keno" width="360" height="280"></canvas>
        <p class="games__result" data-result="keno"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'keno', 'cost' => $costs['keno'] ?? 20]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'keno']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="keno">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="keno">
            <div class="games__keno-grid" data-keno-grid>
                <?php for ($i = 1; $i <= 40; $i++) : ?>
                    <button class="games__keno-btn" type="button" data-keno-num="<?= $i ?>"><?= $i ?></button>
                <?php endfor; ?>
            </div>
            <input type="hidden" name="choice" data-keno-input>
            <p class="games__hint">Choisissez 5 numéros. 20 sont tirés. 5/5 rapporte 50× la mise.</p>
            <button class="button button--primary" type="submit" disabled data-keno-submit>Tirer (<?= e($costs['keno'] ?? 20) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Lucky Boxes ------------------------------------------------- ?>
<section class="games__panel" data-panel="lucky_boxes" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="lucky_boxes" width="360" height="240"></canvas>
        <p class="games__result" data-result="lucky_boxes"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'lucky_boxes', 'cost' => $costs['lucky_boxes'] ?? 25]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'lucky_boxes']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="lucky_boxes">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="lucky_boxes">
            <button class="button button--primary" type="submit">Ouvrir (<?= e($costs['lucky_boxes'] ?? 25) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Video Poker --------------------------------------------------- ?>
<section class="games__panel" data-panel="video_poker" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="video_poker" width="400" height="260"></canvas>
        <p class="games__result" data-result="video_poker"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'video_poker', 'cost' => $costs['video_poker'] ?? 30]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'video_poker']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="video_poker">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="video_poker">
            <input type="hidden" name="choice" value="keep:11111" data-vp-input>
            <p class="games__hint">Cliquez sur les cartes pour les conserver (vert = gardée).</p>
            <button class="button button--primary" type="submit" data-vp-submit>Tirer (<?= e($costs['video_poker'] ?? 30) ?> pts)</button>
        </form>
    </div>
</section>

<?php // --- Baccarat ------------------------------------------------------- ?>
<section class="games__panel" data-panel="baccarat" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="baccarat" width="380" height="300"></canvas>
        <p class="games__result" data-result="baccarat"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'baccarat', 'cost' => $costs['baccarat'] ?? 25]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'baccarat']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="baccarat">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="baccarat">
            <div class="games__choices">
                <button class="games__choice-btn" type="submit" name="choice" value="joueur" data-choice="joueur">Joueur ×1,95</button>
                <button class="games__choice-btn" type="submit" name="choice" value="egalite" data-choice="egalite">Égalité ×8</button>
                <button class="games__choice-btn" type="submit" name="choice" value="banque" data-choice="banque">Banque ×1,95</button>
            </div>
        </form>
    </div>
</section>

<?php // --- Sic Bo --------------------------------------------------------- ?>
<section class="games__panel" data-panel="sic_bo" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="sic_bo" width="340" height="260"></canvas>
        <p class="games__result" data-result="sic_bo"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'sic_bo', 'cost' => $costs['sic_bo'] ?? 20]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'sic_bo']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="sic_bo">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="sic_bo">
            <div class="games__choices">
                <button class="games__choice-btn" type="submit" name="choice" value="small" data-choice="small">Petit ×1,8</button>
                <button class="games__choice-btn" type="submit" name="choice" value="big" data-choice="big">Grand ×1,8</button>
                <button class="games__choice-btn" type="submit" name="choice" value="triple" data-choice="triple">Triple ×30</button>
            </div>
            <div class="games__sicbo-picker">
                <p class="games__sicbo-label">Triple précis (×150) / Double précis (×10)</p>
                <div class="games__sicbo-grid">
                    <?php for ($d = 1; $d <= 6; $d++): ?>
                        <button class="games__sicbo-btn" type="submit" name="choice" value="specific_triple:<?= $d ?>" data-choice="specific_triple:<?= $d ?>">Triple <?= $d ?></button>
                    <?php endfor; ?>
                    <?php for ($d = 1; $d <= 6; $d++): ?>
                        <button class="games__sicbo-btn" type="submit" name="choice" value="specific_double:<?= $d ?>" data-choice="specific_double:<?= $d ?>">Double <?= $d ?></button>
                    <?php endfor; ?>
                </div>
            </div>
        </form>
    </div>
</section>

<?php // --- Dragon Tiger --------------------------------------------------- ?>
<section class="games__panel" data-panel="dragon_tiger" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="dragon_tiger" width="340" height="280"></canvas>
        <p class="games__result" data-result="dragon_tiger"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'dragon_tiger', 'cost' => $costs['dragon_tiger'] ?? 15]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'dragon_tiger']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="dragon_tiger">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="dragon_tiger">
            <div class="games__choices">
                <button class="games__choice-btn" type="submit" name="choice" value="dragon" data-choice="dragon">Dragon ×1,95</button>
                <button class="games__choice-btn" type="submit" name="choice" value="egalite" data-choice="egalite">Égalité ×8</button>
                <button class="games__choice-btn" type="submit" name="choice" value="tigre" data-choice="tigre">Tigre ×1,95</button>
            </div>
        </form>
    </div>
</section>

<?php // --- Limbo ---------------------------------------------------------- ?>
<section class="games__panel" data-panel="limbo" hidden>
    <div class="games__stage">
        <canvas class="games__canvas" data-canvas="limbo" width="340" height="260"></canvas>
        <p class="games__result" data-result="limbo"></p>
    </div>
    <?= $view->include('games.partials.rules', ['id' => 'limbo', 'cost' => $costs['limbo'] ?? 10]) ?>
    <?= $view->include('games.partials.explain', ['id' => 'limbo']) ?>
    <div class="games__controls">
        <form class="games__form" method="post" action="/mini-jeux/jouer" data-game-form="limbo">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="game" value="limbo">
            <div class="games__number-picker">
                <label for="limbo-choice">Multiplicateur cible</label>
                <input class="games__number-input" id="limbo-choice" type="range" min="1.1" max="100" step="0.1" value="2" name="choice" data-choice-input="limbo">
                <span class="games__number-display" data-choice-display="limbo">×2</span>
            </div>
            <button class="button button--primary" type="submit">Lancer (<?= e($costs['limbo'] ?? 10) ?> pts)</button>
        </form>
    </div>
</section>

