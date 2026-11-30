<?php

declare(strict_types=1);

/**
 * Activité agrégée par membre du staff.
 *
 * Synthèse des décisions de modération sur une période donnée,
 * classée par auteur. Aucune donnée comportementale (Zero Log) :
 * seules les actions enregistrées au journal sont comptées.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var int $days
 * @var array<int, array<string, mixed>> $staff
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Activité du staff</h1>
        <p class="page__subtitle">
            Décisions de modération sur les <?= e((string) $days) ?> derniers jours.
        </p>
    </div>
    <form class="staff-search" method="get" action="/moderation/journal/activite-staff">
        <div class="field">
            <label class="field__label" for="champ-jours">Période (jours)</label>
            <input class="field__input" type="number" id="champ-jours" name="jours"
                   value="<?= e((string) $days) ?>" min="1" max="365" class="staff-activity__days">
        </div>
        <button class="button button--primary button--small" type="submit">Actualiser</button>
    </form>
</header>

<?php if ($staff === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'users',
        'title' => 'Aucune activité',
        'text' => 'Aucune décision de modération sur cette période.',
    ]) ?>
<?php else : ?>
    <div class="table">
        <table>
            <thead>
                <tr>
                    <th>Membre du staff</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Torrents</th>
                    <th class="text-right">Signalements</th>
                    <th class="text-right">Sanctions</th>
                    <th class="text-right">Rôles</th>
                    <th class="text-right">Interdictions</th>
                    <th class="text-right">H&amp;R</th>
                    <th>Dernière action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($staff as $member) : ?>
                    <tr>
                        <td>
                            <a href="/moderation/journal?staff=<?= e((string) $member['id']) ?>">
                                <?= e((string) $member['username']) ?>
                            </a>
                        </td>
                        <td class="text-right staff-activity__total">
                            <?= e((string) $member['total']) ?>
                        </td>
                        <td class="text-right"><?= e((string) ($member['torrents'] ?? 0)) ?></td>
                        <td class="text-right"><?= e((string) ($member['reports'] ?? 0)) ?></td>
                        <td class="text-right"><?= e((string) ($member['sanctions'] ?? 0)) ?></td>
                        <td class="text-right"><?= e((string) ($member['roles'] ?? 0)) ?></td>
                        <td class="text-right"><?= e((string) ($member['module_bans'] ?? 0)) ?></td>
                        <td class="text-right"><?= e((string) ($member['hr_actions'] ?? 0)) ?></td>
                        <td class="muted"><?= e(relative_time((string) ($member['last_action'] ?? ''))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="form-actions">
        <a class="button button--small button--ghost" href="/moderation/journal">
            Voir le journal détaillé
        </a>
    </p>
<?php endif; ?>
<?php $view->stop(); ?>
