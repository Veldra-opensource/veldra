<?php

declare(strict_types=1);

/**
 * Récompenses : progression, points bonus et badges.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $rewards
 */

$view->extend('layouts.app');
$view->start('content');

$level = (int) ($rewards['level'] ?? 0);
$experience = (int) ($rewards['experience'] ?? 0);
$reputation = (int) ($rewards['reputation'] ?? 0);
$bonusPoints = (float) ($rewards['bonusPoints'] ?? 0.0);
$bonus = $rewards['bonus'] ?? ['breakdown' => []];
$bonusBreakdown = $bonus['breakdown'] ?? [];
$bonusRate = (int) ($rewards['bonusRate'] ?? 10);
$creditedUpload = (int) ($currentUser?->creditedUpload ?? 0);
$owned = $rewards['owned'] ?? [];
$catalog = $rewards['catalog'] ?? [];
$nextThreshold = $rewards['nextLevelThreshold'] ?? null;

// Libellés des motifs de points bonus : la vue affiche, elle ne traduit pas de
// clé technique à l'écran.
$motifsBonus = [
    'seed' => 'Seed',
    'rare_seed' => 'Seed rare',
    'spend' => 'Dépenses',
    'badge' => 'Badges',
    'grant' => 'Attributions staff',
    'event' => 'Concours',
    'purchase' => 'Achats boutique',
    'gift' => 'Dons',
    'mobile_wheel' => 'Roue de la fortune',
    'game' => 'Mini-jeux',
];

$badgeCards = static function (array $badge) use ($view): void {
    ?>
    <li class="badge-card <?= $badge['owned'] ? 'badge-card--owned' : 'badge-card--locked' ?>"
        data-badge-color="<?= e((string) $badge['color']) ?>">
        <span class="badge-card__icon" aria-hidden="true">
            <?= $view->include('components.icon', ['name' => $badge['icon']]) ?>
        </span>
        <div class="badge-card__body">
            <p class="badge-card__name"><?= e($badge['name']) ?></p>
            <p class="badge-card__desc"><?= e($badge['description']) ?></p>
            <?php // La prime est annoncée avant l'obtention : c'est ce qui
                  // donne envie d'aller la chercher. Une fois le badge acquis,
                  // la date remplace l'annonce — la récompense est derrière. ?>
            <?php if ($badge['owned']) : ?>
                <p class="badge-card__date">Obtenu le <?= e(short_date($badge['awarded_at'] ?? null)) ?></p>
            <?php elseif ((int) ($badge['reward_points'] ?? 0) > 0) : ?>
                <p class="badge-card__reward">+<?= e((string) (int) $badge['reward_points']) ?> points bonus</p>
            <?php endif; ?>
        </div>
        <span class="badge-card__state">
            <?= $badge['owned'] ? 'Obtenu' : 'À débloquer' ?>
        </span>
    </li>
    <?php
};
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Récompenses</h1>
        <p class="page__subtitle">Votre progression, vos points bonus et vos badges.</p>
    </div>
</header>

<section class="rewards-stats">
    <?= $view->include('components.stat-card', [
        'icon' => 'trophy',
        'label' => 'Niveau',
        'value' => (string) $level,
        'hint' => $nextThreshold !== null ? (string) $experience . ' XP / ' . $nextThreshold . ' XP' : null,
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'star',
        'label' => 'Réputation',
        'value' => (string) $reputation,
        'hint' => 'Gagnée sur le forum : réactions reçues et meilleures réponses',
    ]) ?>
    <?= $view->include('components.stat-card', [
        'icon' => 'gift',
        'label' => 'Points bonus',
        'value' => number_format($bonusPoints, 2, ',', ' '),
        'hint' => 'Gagnés en seedant, convertibles en upload crédité',
    ]) ?>
</section>

<?php // Une seule grille : la liste « Vos badges » répétait le catalogue en
      // le filtrant, alors que celui-ci distingue déjà l'obtenu du reste. Deux
      // fois la même carte à quelques centimètres d'écart obligeait à comparer
      // pour comprendre ce qui les différenciait. ?>
<section class="card rewards__card">
    <header class="card__header">
        <h2 class="card__title">Badges</h2>
        <p class="card__meta"><?= e((string) count($owned)) ?> obtenu<?= count($owned) > 1 ? 's' : '' ?> sur <?= e((string) count($catalog)) ?></p>
    </header>

    <ul class="badges-grid">
        <?php foreach ($catalog as $badge) : ?>
            <?php $badgeCards($badge); ?>
        <?php endforeach; ?>
    </ul>
</section>

<?php if ($bonusBreakdown !== []) : ?>
    <section class="card rewards__card">
        <header class="card__header">
            <h2 class="card__title">D’où viennent vos points bonus</h2>
            <a class="card__hint" href="/recompenses/historique">Voir l’historique détaillé →</a>
        </header>

        <ul class="settings__breakdown">
            <?php foreach ($bonusBreakdown as $ligne) : ?>
                <li>
                    <span><?= e($motifsBonus[$ligne['reason']] ?? $ligne['reason']) ?></span>
                    <span class="settings__breakdown-value">
                        <?= e(number_format((float) $ligne['total'], 2, ',', ' ')) ?> pts
                        <span class="settings__breakdown-count">(<?= e($ligne['count']) ?>)</span>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="card rewards__card">
    <header class="card__header">
        <h2 class="card__title">Dépenser vos points</h2>
    </header>

    <p class="rewards__shop-text">
        Upload crédité, freeleech personnel, invitations : tout ce qui s’échange
        contre des points bonus se trouve en boutique.
    </p>

    <p class="form-actions">
        <a class="button button--primary" href="/boutique">Aller à la boutique</a>
    </p>
</section>

<?php $view->stop(); ?>
