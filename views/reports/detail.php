<?php

declare(strict_types=1);

/**
 * Détail d'un signalement, pour le staff.
 *
 * Notes internes et traitement se partagent la page : la note n'est jamais
 * montrée au signaleur, le traitement est public. La note n'exige pas le droit
 * de trancher — la décision, si.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $report
 * @var array<string, string> $reasons
 * @var array<int, array<string, mixed>> $notes
 * @var string $csrfToken
 * @var callable(string): bool $can
 */

$view->extend('layouts.app');
$view->start('content');

$id = (int) $report['id'];
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Signalement #<?= e($id) ?></h1>
        <p class="page__subtitle">
            <?= e($reasons[$report['reason']] ?? $report['reason']) ?>
            · signalé par <?= e($report['reporter_name']) ?>
            · <?= e(relative_time((string) $report['created_at'])) ?>
        </p>
    </div>
</header>

<section class="card">
    <h3 class="settings__section">Contenu signalé</h3>
    <p>
        <?= e($report['subject_type']) ?> #<?= e($report['subject_id']) ?>
    </p>
    <?php if ($report['details'] !== null && $report['details'] !== '') : ?>
        <blockquote class="report__details"><?= e($report['details']) ?></blockquote>
    <?php endif; ?>

    <?php if ($report['status'] === 'open') : ?>
        <?php if ($can('moderation.handle_reports')) : ?>
            <form class="report__actions" method="post" action="/moderation/signalements/<?= e($id) ?>/cloturer">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

                <div class="field">
                    <label class="field__label" for="champ-resolution">Résolution (facultatif)</label>
                    <input class="field__input" id="champ-resolution" type="text"
                           name="resolution" maxlength="255" placeholder="Ce que la décision retient">
                </div>

                <div class="form__actions">
                    <button class="button button--primary" type="submit" name="decision" value="handled">Retenir</button>
                    <button class="button button--ghost" type="submit" name="decision" value="rejected">Écarter</button>
                </div>
            </form>
        <?php endif; ?>
    <?php else : ?>
        <p class="report__resolution">
            <?= $report['status'] === 'handled' ? 'Retenu' : 'Écarté' ?>
            <?php if ($report['handler_name'] !== null) : ?>
                par <?= e($report['handler_name']) ?>
            <?php endif; ?>
            <?php if ($report['resolution'] !== null && $report['resolution'] !== '') : ?>
                — <?= e($report['resolution']) ?>
            <?php endif; ?>
        </p>
    <?php endif; ?>
</section>

<section class="card">
    <h3 class="settings__section">Notes internes du staff</h3>

    <?php if ($notes === []) : ?>
        <p class="muted">Aucune note pour le moment.</p>
    <?php else : ?>
        <ul class="notes">
            <?php foreach ($notes as $note) : ?>
                <li class="notes__item">
                    <p class="queue__meta">
                        <?= e($note['author_name']) ?> · <?= e(relative_time((string) $note['created_at'])) ?>
                    </p>
                    <p><?= e($note['note']) ?></p>
                    <?php if ($can('moderation.notes')) : ?>
                        <form method="post" action="/moderation/signalements/<?= e($id) ?>/notes/<?= e($note['id']) ?>/supprimer">
                            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                            <button class="button button--ghost button--small" type="submit"
                                    data-confirm="Supprimer cette note ?">
                                Supprimer
                            </button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($can('moderation.notes')) : ?>
        <form class="form" method="post" action="/moderation/signalements/<?= e($id) ?>/notes/ajouter">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <?= $view->include('components.field', [
                'name' => 'note',
                'label' => 'Ajouter une note',
                'type' => 'textarea',
                'rows' => 3,
                'required' => true,
                'hint' => 'Visible du staff uniquement.',
            ]) ?>
            <div class="form__actions">
                <button class="button button--primary button--small" type="submit">Ajouter</button>
            </div>
        </form>
    <?php endif; ?>
</section>
<?php $view->stop(); ?>
