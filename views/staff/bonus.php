<?php

declare(strict_types=1);

/**
 * Attribution de points bonus par le staff.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $roles
 * @var array<int, array<string, mixed>> $recent
 * @var int $pointsPerGigabyte
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Points bonus</h1>
        <p class="page__subtitle">
            Créditer un membre ou récompenser tout un rôle.
            <?= e($pointsPerGigabyte) ?> points valent 1 Go d’upload crédité.
        </p>
    </div>
</header>

<div class="alert alert--info" role="status">
    <span>
        Un montant négatif retire des points. Chaque attribution est inscrite au
        registre avec votre pseudo : elle se relit, elle ne s’efface pas.
    </span>
</div>

<div class="bonus-grid">
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">À un membre</h2>
        </header>

        <form class="form" method="post" action="/moderation/bonus/accorder">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

            <div class="field">
                <label class="field__label" for="username">Pseudo <span class="field__required">*</span></label>
                <input class="field__input" id="username" type="text" name="username"
                       maxlength="32" required autocomplete="off" data-username-suggest>
                <p class="field__hint">Tapez les premières lettres : les pseudos correspondants sont proposés.</p>
            </div>

            <div class="field">
                <label class="field__label" for="amount">Points <span class="field__required">*</span></label>
                <input class="field__input" id="amount" type="number" name="amount"
                       step="0.01" min="-100000" max="100000" required>
                <p class="field__hint">Négatif pour retirer des points.</p>
            </div>

            <div class="form-actions">
                <button class="button button--primary" type="submit">Attribuer</button>
            </div>
        </form>
    </section>

    <section class="card">
        <header class="card__header">
            <h2 class="card__title">À tout un rôle</h2>
        </header>

        <form class="form" method="post" action="/moderation/bonus/accorder-role">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

            <div class="field">
                <label class="field__label" for="role_id">Rôle <span class="field__required">*</span></label>
                <select class="field__input field__input--select" id="role_id" name="role_id" required>
                    <option value="">Choisissez un rôle…</option>
                    <?php foreach ($roles as $role) : ?>
                        <option value="<?= e($role['id']) ?>"><?= e($role['display_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="field__hint">Seuls les membres dont c’est le rôle principal sont crédités.</p>
            </div>

            <div class="field">
                <label class="field__label" for="role_amount">Points <span class="field__required">*</span></label>
                <input class="field__input" id="role_amount" type="number" name="amount"
                       step="0.01" min="-100000" max="100000" required>
            </div>

            <div class="form-actions">
                <button class="button button--primary" type="submit"
                        data-confirm="Attribuer ces points à tous les membres du rôle ?">
                    Distribuer
                </button>
            </div>
        </form>
    </section>
</div>

<section class="card">
    <header class="card__header">
        <h2 class="card__title">Dernières attributions</h2>
    </header>

    <?php if ($recent === []) : ?>
        <p class="empty__text">Aucune attribution pour le moment.</p>
    <?php else : ?>
        <div class="table">
            <table>
                <thead>
                <tr>
                    <th>Membre</th>
                    <th>Points</th>
                    <th>Par</th>
                    <th>Quand</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recent as $ligne) : ?>
                    <tr>
                        <td><?= e($ligne['member']) ?></td>
                        <td class="<?= (float) $ligne['delta'] < 0 ? 'bonus-delta--down' : 'bonus-delta--up' ?>">
                            <?= (float) $ligne['delta'] > 0 ? '+' : '' ?><?= e(number_format((float) $ligne['delta'], 2, ',', ' ')) ?>
                        </td>
                        <td><?= e($ligne['staff'] ?? '—') ?></td>
                        <td><?= e(relative_time((string) $ligne['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php $view->stop(); ?>
