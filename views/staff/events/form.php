<?php

declare(strict_types=1);

/**
 * Formulaire d'événement (création ou édition).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed>|null $event
 * @var array<string, array{label: string, description: string, action: string}> $types
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$event ??= null;
$isEdit = $event !== null;

$action = $isEdit
    ? '/moderation/evenements/' . (int) $event['id']
    : '/moderation/evenements/stocker';
?>
<header class="page__header">
    <div>
        <h1 class="page__title"><?= $isEdit ? 'Modifier l\'événement' : 'Nouvel événement' ?></h1>
        <p class="page__subtitle">
            Le classement mesure des actions datées uniquement : publication, message, commentaire,
            points bonus gagnés. Les compteurs cumulés (seed, upload) ne sont pas mesurables sur
            période pour respecter la Zero Log.
        </p>
    </div>
</header>

<form class="form card" method="post" action="<?= e($action) ?>">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <?= $view->include('components.field', [
        'name' => 'title',
        'label' => 'Titre',
        'required' => true,
        'value' => $isEdit ? (string) $event['title'] : null,
        'hint' => 'Ex. « Le mois des publications » ou « Chasse aux commentaires ».',
        'attributes' => ['maxlength' => 190],
    ]) ?>

    <?= $view->include('components.field', [
        'name' => 'description',
        'label' => 'Description',
        'required' => false,
        'value' => $isEdit && $event['description'] !== null ? (string) $event['description'] : null,
        'attributes' => ['maxlength' => 2000],
    ]) ?>

    <div class="field">
        <label class="field__label" for="champ-type">Type de concours <span class="field__required" aria-hidden="true">*</span></label>
        <select class="field__input field__input--select" id="champ-type" name="type" required>
            <?php foreach ($types as $valeur => $meta) : ?>
                <option value="<?= e($valeur) ?>"<?= $isEdit && $event['type'] === $valeur ? ' selected' : '' ?>>
                    <?= e($meta['label']) ?> — <?= e($meta['description']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="field__hint">
            Compté sur la période du concours. Les actions d'un membre restreint ou sanctionné ne comptent pas.
        </p>
    </div>

    <div class="form__row">
        <?= $view->include('components.field', [
            'name' => 'starts_at',
            'label' => 'Début',
            'required' => true,
            'type' => 'datetime-local',
            'value' => $isEdit ? str_replace(' ', 'T', substr((string) $event['starts_at'], 0, 16)) : null,
        ]) ?>
        <?= $view->include('components.field', [
            'name' => 'ends_at',
            'label' => 'Fin',
            'required' => true,
            'type' => 'datetime-local',
            'value' => $isEdit ? str_replace(' ', 'T', substr((string) $event['ends_at'], 0, 16)) : null,
            'hint' => 'À la clôture, les trois premiers reçoivent leurs points automatiquement.',
        ]) ?>
    </div>

    <div class="form__row">
        <?= $view->include('components.field', [
            'name' => 'prize_first',
            'label' => '1er prix (points)',
            'required' => false,
            'type' => 'number',
            'step' => '0.01',
            'value' => $isEdit && $event['prize_first'] !== null ? (string) $event['prize_first'] : null,
            'attributes' => ['min' => '0'],
        ]) ?>
        <?= $view->include('components.field', [
            'name' => 'prize_second',
            'label' => '2e prix (points)',
            'required' => false,
            'type' => 'number',
            'step' => '0.01',
            'value' => $isEdit && $event['prize_second'] !== null ? (string) $event['prize_second'] : null,
            'attributes' => ['min' => '0'],
        ]) ?>
        <?= $view->include('components.field', [
            'name' => 'prize_third',
            'label' => '3e prix (points)',
            'required' => false,
            'type' => 'number',
            'step' => '0.01',
            'value' => $isEdit && $event['prize_third'] !== null ? (string) $event['prize_third'] : null,
            'attributes' => ['min' => '0'],
        ]) ?>
    </div>

    <div class="form__actions">
        <button class="button button--primary" type="submit">
            <?= $isEdit ? 'Enregistrer les modifications' : 'Créer l’événement' ?>
        </button>
        <a class="button button--ghost" href="/moderation/evenements">Annuler</a>
    </div>
</form>
<?php $view->stop(); ?>
