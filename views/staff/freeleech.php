<?php

declare(strict_types=1);

/**
 * Pilotage du freeleech global.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{active: bool, until_at: ?string, weekday: int} $state
 * @var bool $enCours
 * @var string $raison
 * @var bool $hebdo
 * @var array<int, string> $weekdays
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

// Le champ datetime-local attend « Y-m-dTH:i » ; la base stocke un datetime SQL.
$until = '';

if ($state['until_at'] !== null && $state['until_at'] !== '') {
    $horodatage = strtotime($state['until_at']);
    $until = $horodatage !== false ? date('Y-m-d\TH:i', $horodatage) : '';
}
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Freeleech</h1>
        <p class="page__subtitle">
            Pendant un freeleech, les téléchargements ne comptent pas dans le ratio.
        </p>
    </div>
</header>

<div class="alert <?= $enCours ? 'alert--success' : 'alert--info' ?>" role="status">
    <span>
        <?php if ($enCours) : ?>
            <strong>Freeleech en cours.</strong>
            <?= $raison !== '' ? e($raison) : 'Aucune raison affichée aux membres.' ?>
            <?php if ($until !== '') : ?>
                Il s’arrêtera le <?= e(date('d/m/Y à H\hi', strtotime((string) $state['until_at']))) ?>.
            <?php endif; ?>
        <?php else : ?>
            Aucun freeleech en cours.
            <?php if ($hebdo) : ?>
                Le prochain aura lieu <?= e(mb_strtolower($weekdays[$state['weekday']] ?? '')) ?>.
            <?php endif; ?>
        <?php endif; ?>
    </span>
</div>

<form class="form card" method="post" action="/moderation/freeleech">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <section class="settings__group">
        <h2 class="settings__section">Freeleech exceptionnel</h2>

        <label class="toggle">
            <input type="checkbox" name="active" value="1" <?= $state['active'] ? 'checked' : '' ?>>
            <span class="toggle__track" aria-hidden="true"></span>
            <span class="toggle__label">Activer maintenant</span>
        </label>

        <div class="field">
            <label class="field__label" for="reason">Raison affichée aux membres</label>
            <input class="field__input" id="reason" type="text" name="reason"
                   maxlength="190" value="<?= e($raison) ?>"
                   placeholder="Anniversaire du site, panne de tracker…">
            <p class="field__hint">Facultative, mais un freeleech sans explication inquiète plus qu’il ne réjouit.</p>
        </div>

        <div class="field">
            <label class="field__label" for="until">Fin automatique</label>
            <input class="field__input" id="until" type="datetime-local" name="until" value="<?= e($until) ?>">
            <p class="field__hint">
                Laissez vide pour un freeleech sans terme. Une date déjà passée
                est ignorée plutôt que d’éteindre aussitôt ce qui vient d’être
                allumé.
            </p>
        </div>
    </section>

    <section class="settings__group">
        <h2 class="settings__section">Freeleech hebdomadaire</h2>

        <label class="toggle">
            <input type="checkbox" name="weekly" value="1" <?= $hebdo ? 'checked' : '' ?>>
            <span class="toggle__track" aria-hidden="true"></span>
            <span class="toggle__label">Un jour par semaine, automatiquement</span>
        </label>

        <div class="field">
            <label class="field__label" for="weekday">Jour</label>
            <select class="field__input field__input--select" id="weekday" name="weekday">
                <?php foreach ($weekdays as $numero => $nom) : ?>
                    <option value="<?= e($numero) ?>"
                        <?= ($state['weekday'] === 0 ? 3 : $state['weekday']) === $numero ? 'selected' : '' ?>>
                        <?= e($nom) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </section>

    <div class="form-actions">
        <button class="button button--primary" type="submit">Enregistrer</button>
    </div>
</form>
<?php $view->stop(); ?>
