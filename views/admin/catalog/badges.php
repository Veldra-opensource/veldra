<?php

declare(strict_types=1);

/**
 * Gestion des badges : liste, création et édition.
 *
 * Un badge peut être automatique (critère + palier) ou remis à la main
 * (critère vide). Sa couleur est libre tant qu'elle reste un hexadécimal ;
 * le libellé du critère est affiché à côté de la liste.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $badges
 * @var list<string> $rules
 * @var array<string, string> $ruleLabels
 * @var array<string, mixed>|null $edition
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$edition ??= null;
$cible = $edition ?? [];
$nom = (string) ($cible['name'] ?? '');
$slug = (string) ($cible['slug'] ?? '');
$description = (string) ($cible['description'] ?? '');
$icon = (string) ($cible['icon'] ?? 'trophy');
$color = (string) ($cible['color'] ?? '#4f7cff');
$rule = (string) ($cible['rule'] ?? '');
$threshold = (string) ($cible['threshold'] ?? '0');
$rewardPoints = (string) ($cible['reward_points'] ?? '0');
$position = (string) ($cible['position'] ?? '0');
$action = $edition === null
    ? '/administration/catalogue/badges/stocker'
    : '/administration/catalogue/badges/' . (int) $edition['id'];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Badges</h1>
        <p class="page__subtitle">
            <a class="page__back" href="/administration/catalogue">&larr; Catalogue</a>
        </p>
    </div>
</header>

<form class="form" method="post" action="<?= e($action) ?>">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
    <section class="card settings__card">
        <h3 class="settings__section">
            <?= $edition === null ? 'Nouveau badge' : 'Modifier — ' . e($edition['name']) ?>
        </h3>

        <div class="field">
            <label class="field__label" for="badge-nom">Nom</label>
            <input class="field__input" id="badge-nom" type="text" name="name"
                   value="<?= e($nom) ?>" maxlength="80" required>
        </div>

        <div class="field">
            <label class="field__label" for="badge-slug">Slug</label>
            <input class="field__input" id="badge-slug" type="text" name="slug"
                   value="<?= e($slug) ?>" maxlength="50" placeholder="laissez vide pour générer">
        </div>

        <div class="field">
            <label class="field__label" for="badge-description">Description</label>
            <input class="field__input" id="badge-description" type="text" name="description"
                   value="<?= e($description) ?>" maxlength="255">
        </div>

        <div class="form form--inline">
            <div class="field">
                <label class="field__label" for="badge-icon">Icône</label>
                <input class="field__input" id="badge-icon" type="text" name="icon"
                       value="<?= e($icon) ?>" maxlength="30">
            </div>

            <div class="field">
                <label class="field__label" for="badge-color">Couleur</label>
                <input class="field__input" id="badge-color" type="text" name="color"
                       value="<?= e($color) ?>" maxlength="7" placeholder="#4f7cff">
            </div>

            <div class="field">
                <label class="field__label" for="badge-position">Position</label>
                <input class="field__input" id="badge-position" type="number" name="position"
                       value="<?= e($position) ?>" min="0" max="9999">
            </div>
        </div>

        <div class="form form--inline">
            <div class="field">
                <label class="field__label" for="badge-rule">Critère</label>
                <select class="field__input" id="badge-rule" name="rule">
                    <option value="">— Remis à la main —</option>
                    <?php foreach ($rules as $candidate) : ?>
                        <option value="<?= e($candidate) ?>" <?= $rule === $candidate ? 'selected' : '' ?>>
                            <?= e($ruleLabels[$candidate] ?? $candidate) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="badge-threshold">Palier</label>
                <input class="field__input" id="badge-threshold" type="number" name="threshold"
                       value="<?= e($threshold) ?>" min="0" max="1000000000">
            </div>

            <div class="field">
                <label class="field__label" for="badge-reward">Points de récompense</label>
                <input class="field__input" id="badge-reward" type="number" name="reward_points"
                       value="<?= e($rewardPoints) ?>" min="0" max="1000000000">
            </div>
        </div>

        <div class="form-actions">
            <button class="button button--primary" type="submit">
                <?= $edition === null ? 'Créer' : 'Enregistrer' ?>
            </button>
            <?php if ($edition !== null) : ?>
                <a class="button button--ghost" href="/administration/catalogue/badges">Annuler</a>
            <?php endif; ?>
        </div>
    </section>
</form>

<?php if ($badges === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'trophy',
        'title' => 'Aucun badge',
        'text' => 'Créez le premier badge du site.',
    ]) ?>
<?php else : ?>
    <div class="card table">
        <table>
            <thead>
            <tr>
                <th>Badge</th>
                <th>Slug</th>
                <th>Critère</th>
                <th>Palier</th>
                <th>Points</th>
                <th>Porteurs</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($badges as $badge) : ?>
                <tr>
                    <td>
                        <?= $view->include('components.icon', ['name' => $badge['icon']]) ?>
                        <strong><?= e($badge['name']) ?></strong>
                        <span class="muted">— <?= e($badge['description']) ?></span>
                    </td>
                    <td><code><?= e($badge['slug']) ?></code></td>
                    <td>
                        <?= $badge['rule'] === null ? '<span class="muted">manuelle</span>' : e($ruleLabels[$badge['rule']] ?? $badge['rule']) ?>
                    </td>
                    <td><?= e((string) $badge['threshold']) ?></td>
                    <td><?= e((string) $badge['reward_points']) ?></td>
                    <td><?= e((string) $badge['award_count']) ?></td>
                    <td class="table__actions">
                        <a class="button button--ghost button--small"
                           href="/administration/catalogue/badges?modifier=<?= e((string) $badge['id']) ?>">Modifier</a>
                        <form method="post"
                              action="/administration/catalogue/badges/<?= e((string) $badge['id']) ?>/supprimer"
                              data-confirm="Supprimer le badge « <?= e($badge['name']) ?> » ?">
                            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                            <button class="button button--danger button--small" type="submit">Supprimer</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php $view->stop(); ?>
