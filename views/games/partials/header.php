<?php

declare(strict_types=1);

/**
 * En-tête des mini-jeux : sélecteur par catégorie, solde, bouton son.
 *
 * @var array<int, array<string, mixed>> $jeux
 * @var array<string, string> $categories
 * @var float $solde
 */
?>
<header class="page__header games__header">
    <div class="games__title-row">
<h1 class="page__title">Mini-jeux</h1>
<nav class="games__selector" role="tablist" aria-label="Jeux">
    <button class="games__cat games__cat--active" type="button" data-tab="lobby" aria-selected="true" title="Accueil">
        <span class="games__cat-icon">🏠</span>
        <span class="games__cat-label">Accueil</span>
    </button>
    <?php foreach ($categories as $catId => $catLabel) : ?>
        <div class="games__cat-group" data-cat-group>
            <button class="games__cat" type="button" data-cat-toggle aria-expanded="false" aria-haspopup="true">
                <span class="games__cat-label"><?= e($catLabel) ?></span>
                <span class="games__cat-chevron" aria-hidden="true">▾</span>
            </button>
            <div class="games__cat-menu" data-cat-menu hidden>
                <?php foreach ($jeux as $jeu) : ?>
                    <?php if ($jeu['category'] !== $catId) : ?>
                        <?php continue; ?>
                    <?php endif; ?>
                    <button class="games__cat-item" type="button" data-tab="<?= e($jeu['id']) ?>" aria-selected="false">
                        <span class="games__cat-item-icon games__icon--<?= e($jeu['icon']) ?>"></span>
                        <span class="games__cat-item-name"><?= e($jeu['name']) ?></span>
                        <span class="games__cat-item-cost"><?= e($jeu['cost']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</nav>
    </div>

    <p class="games__balance">
<span class="games__balance-value" data-balance="<?= e((string) $solde) ?>"><?= e(number_format($solde, 0, ',', ' ')) ?></span>
<span class="games__balance-label">points</span>
    </p>

    <button class="games__sound-toggle" type="button" data-sound-toggle aria-pressed="false" title="Couper les sons">
<span class="games__sound-icon" data-sound-icon>🔊</span>
    </button>
</header>
