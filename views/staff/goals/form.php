<?php

declare(strict_types=1);

/**
 * Formulaire d'objectif (création ou édition).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed>|null $goal
 * @var array<string, string> $metrics
 * @var array<string, string> $periods
 * @var string $csrfToken
 */

use AtlasTorrent\Services\GoalService;

$view->extend('layouts.app');
$view->start('content');

$goal ??= null;
$isEdit = $goal !== null;

$action = $isEdit
    ? '/moderation/objectifs/' . (int) $goal['id']
    : '/moderation/objectifs/stocker';
?>
<header class="page__header">
    <div>
        <h1 class="page__title"><?= $isEdit ? 'Modifier l\'objectif' : 'Nouvel objectif' ?></h1>
        <p class="page__subtitle">
            L'objectif est proposé sur le tableau de bord de chaque membre, avec sa progression.
        </p>
    </div>
</header>

<form class="form card" method="post" action="<?= e($action) ?>">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <?= $view->include('components.field', [
        'name' => 'title',
        'label' => 'Titre',
        'required' => true,
        'value' => $isEdit ? (string) $goal['title'] : null,
        'hint' => 'Ex. « Publiez 3 torrents ce mois-ci » ou « Seeder 24 heures ».',
        'attributes' => ['maxlength' => 190],
    ]) ?>

    <?= $view->include('components.field', [
        'name' => 'description',
        'label' => 'Description',
        'required' => false,
        'value' => $isEdit && $goal['description'] !== null ? (string) $goal['description'] : null,
        'attributes' => ['maxlength' => 500],
    ]) ?>

    <div class="field">
        <label class="field__label" for="champ-metric">Métrique <span class="field__required" aria-hidden="true">*</span></label>
        <select class="field__input field__input--select" id="champ-metric" name="metric" required>
            <?php foreach ($metrics as $valeur => $libelle) : ?>
                <option value="<?= e($valeur) ?>"<?= $isEdit && $goal['metric'] === $valeur ? ' selected' : '' ?>>
                    <?= e($libelle) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="field__hint" id="champ-metric-aide">
            Les compteurs cumulés (upload, seed, niveau…) ne se mesurent que « depuis toujours ».
        </p>
    </div>

    <div class="form__row">
        <?= $view->include('components.field', [
            'name' => 'target',
            'label' => 'Cible',
            'required' => true,
            'type' => 'number',
            'step' => '0.01',
            'value' => $isEdit ? (string) $goal['target'] : null,
            'hint' => 'Selon la métrique : Go, heures, niveau, points, nombre d’actions…',
            'attributes' => ['min' => '0.01'],
        ]) ?>

        <div class="field">
            <label class="field__label" for="champ-period">Période</label>
            <select class="field__input field__input--select" id="champ-period" name="period">
                <?php foreach ($periods as $valeur => $libelle) : ?>
                    <option value="<?= e($valeur) ?>"<?= $isEdit && $goal['period'] === $valeur ? ' selected' : '' ?>>
                        <?= e($libelle) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <?= $view->include('components.field', [
        'name' => 'bonus_points',
        'label' => 'Récompense en points bonus (optionnel)',
        'required' => false,
        'type' => 'number',
        'step' => '0.01',
        'min' => '0',
        'value' => $isEdit && $goal['bonus_points'] !== null ? (string) $goal['bonus_points'] : null,
        'hint' => 'Versée une seule fois, quand l’objectif est atteint.',
        'attributes' => ['min' => '0'],
    ]) ?>

    <div class="form__actions">
        <button class="button button--primary" type="submit">
            <?= $isEdit ? 'Enregistrer les modifications' : 'Créer l’objectif' ?>
        </button>
        <a class="button button--ghost" href="/moderation/objectifs">Annuler</a>
    </div>
</form>
<?php $view->stop(); ?>
