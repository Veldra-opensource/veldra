<?php

declare(strict_types=1);

/**
 * Invitations d'un membre.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var int $remaining
 * @var array<int, array<string, mixed>> $invitations
 * @var bool $inviteOnly
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

ob_start();

$etat = static function (array $invitation): array {
    if ($invitation['used_at'] !== null) {
        return ['Utilisée', 'invite--used'];
    }

    if ($invitation['revoked_at'] !== null) {
        return ['Retirée', 'invite--revoked'];
    }

    if ($invitation['expires_at'] !== null && strtotime((string) $invitation['expires_at']) < time()) {
        return ['Expirée', 'invite--expired'];
    }

    return ['En attente', 'invite--pending'];
};
?>
<?php if (!$inviteOnly) : ?>
    <div class="alert alert--info" role="status">
        <span>
            Les inscriptions sont actuellement libres : une invitation n’est pas
            nécessaire pour rejoindre le site.
        </span>
    </div>
<?php endif; ?>

<section class="card settings__card">
    <header class="card__header">
        <h2 class="card__title">Nouvelle invitation</h2>
    </header>

    <?php if (!$canInvite) : ?>
        <p class="empty__text">Vous ne pouvez pas envoyer d’invitations.</p>
    <?php elseif (!$unlimitedInvites && $remaining <= 0) : ?>
        <p class="empty__text">
            Vous n’avez plus de crédit. Retirer une invitation en attente vous
            en rend une.
        </p>
    <?php else : ?>
        <form class="form" method="post" action="/parametres/invitations/creer">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

            <div class="field">
                <label class="field__label" for="note">Pour qui ?</label>
                <input class="field__input" id="note" type="text" name="note" maxlength="190"
                       placeholder="Un rappel pour vous seul : « pour Marc »">
                <p class="field__hint">
                    Facultatif, visible de vous seul. Le code est valable 14 jours
                    et ne sert qu’une fois — vous répondez de qui vous faites entrer.
                </p>
            </div>

            <div class="form-actions">
                <button class="button button--primary" type="submit">Créer une invitation</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<section class="card settings__card">
    <header class="card__header">
        <h2 class="card__title">Vos invitations</h2>
    </header>

    <?php if ($invitations === []) : ?>
        <p class="empty__text">Vous n’avez encore invité personne.</p>
    <?php else : ?>
        <div class="table">
            <table>
                <thead>
                <tr>
                    <th>Code</th>
                    <th>Note</th>
                    <th>État</th>
                    <th>Utilisée par</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($invitations as $invitation) : ?>
                    <?php [$libelle, $classe] = $etat($invitation); ?>
                    <tr>
                        <td><code class="invite__code"><?= e($invitation['code']) ?></code></td>
                        <td><?= e($invitation['note'] ?? '—') ?></td>
                        <td><span class="invite__state <?= e($classe) ?>"><?= e($libelle) ?></span></td>
                        <td><?= e($invitation['used_by_name'] ?? '—') ?></td>
                        <td>
                            <?php if ($libelle === 'En attente') : ?>
                                <form method="post" action="/parametres/invitations/<?= e($invitation['id']) ?>/retirer">
                                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                    <button class="button button--ghost button--small" type="submit">Retirer</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php
echo $view->include('settings.partials.layout', [
    'heading' => 'Invitations',
    'intro' => $canInvite && $unlimitedInvites ? 'Invitations sans limite de crédit.' : ($canInvite && $remaining > 0
        ? $remaining . ' invitation' . ($remaining > 1 ? 's' : '') . ' disponible' . ($remaining > 1 ? 's' : '') . '.'
        : 'Aucune invitation disponible.'),
    'section' => 'invitations',
    'body' => ob_get_clean(),
]);

$view->stop();
?>
