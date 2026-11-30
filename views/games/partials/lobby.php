<?php

declare(strict_types=1);

/**
 * Accueil du casino : présentation et cartes des jeux par catégorie.
 *
 * @var array<int, array<string, mixed>> $jeux
 * @var array<string, string> $categories
 */
?>
<?php // --- Lobby ------------------------------------------------------- ?>
<section class="games__panel games__panel--active" data-panel="lobby">
    <div class="games__lobby">
        <div class="games__lobby-hero">
            <h2 class="games__lobby-title">Casino Veldra</h2>
            <p class="games__lobby-text">
                Bienvenue au casino. Vos points bonus se dépensent ici en
                divertissement. Chaque jeu coûte des points et peut en
                rapporter — mais le hasard penche vers la maison.
            </p>
        </div>

        <?php foreach ($categories as $catId => $catLabel) : ?>
            <section class="games__lobby-section">
                <h2 class="games__lobby-section-title"><?= e($catLabel) ?></h2>
                <div class="games__lobby-grid">
                    <?php foreach ($jeux as $jeu) : ?>
                        <?php if ($jeu['category'] !== $catId) : ?>
                            <?php continue; ?>
                        <?php endif; ?>
                        <article class="games__card" data-card="<?= e($jeu['id']) ?>">
                            <div class="games__card-icon games__icon--<?= e($jeu['icon']) ?>"></div>
                            <h3 class="games__card-name"><?= e($jeu['name']) ?></h3>
                            <p class="games__card-desc"><?= e($jeu['description']) ?></p>
                            <div class="games__card-footer">
                                <span class="games__card-cost"><?= e($jeu['cost']) ?> pts / partie</span>
                                <button class="button button--primary games__card-play" type="button"
                                        data-tab-trigger="<?= e($jeu['id']) ?>">Jouer</button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</section>
