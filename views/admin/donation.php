<?php

declare(strict_types=1);

/**
 * Réglages de la page Donation, à l'écart des paramètres généraux.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $settings
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

// Regroupement visuel par moyen de don : la liste plate venue de la base
// (triée par clé) mélangerait PayPal, virement et crypto sans distinction.
$sections = [
    'Général' => ['donation.enabled', 'donation.intro'],
    'Objectif de financement' => [
        'donation.goal_enabled', 'donation.goal_label', 'donation.goal_target_cents',
    ],
    'Paliers de donateur (badges)' => [
        'donation.tier_bronze_cents', 'donation.tier_silver_cents', 'donation.tier_gold_cents',
    ],
    'Carte bancaire (Stripe)' => ['donation.stripe_enabled', 'donation.stripe_publishable_key'],
    'PayPal' => ['donation.paypal_enabled', 'donation.paypal_link'],
    'Plateforme externe (Ko-fi, Liberapay, Patreon…)' => [
        'donation.platform_enabled', 'donation.platform_name', 'donation.platform_link',
    ],
    'Virement bancaire' => [
        'donation.bank_enabled', 'donation.bank_holder', 'donation.bank_iban', 'donation.bank_bic',
    ],
    'Cryptomonnaie' => [
        'donation.crypto_enabled', 'donation.crypto_btc', 'donation.crypto_eth',
        'donation.crypto_usdt', 'donation.crypto_ltc', 'donation.crypto_xmr',
    ],
];

$byKey = [];
foreach ($settings as $setting) {
    $byKey[(string) $setting['key']] = $setting;
}
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Donation</h1>
        <p class="page__subtitle">
            Moyens de don et boutique d'offres. La clé secrète Stripe se règle
            en <code>.env</code> uniquement (jamais ici — SECURITY.md).
        </p>
    </div>
    <div class="page__actions">
        <a class="button button--primary" href="/administration/donation/offres">Gérer les offres</a>
        <a class="button button--ghost" href="/moderation/dons">Dons en attente</a>
    </div>
</header>

<form class="form" method="post" action="/administration/donation">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <?php foreach ($sections as $titre => $cles) : ?>
        <section class="card settings__card">
            <h3 class="settings__section"><?= e($titre) ?></h3>

            <?php foreach ($cles as $key) : ?>
                <?php
                $setting = $byKey[$key] ?? null;

                if ($setting === null) {
                    continue;
                }

                $type = (string) $setting['type'];
                $value = (string) $setting['value'];
                $description = (string) $setting['description'];
                $label = $description !== '' ? $description : $key;
                ?>
                <div class="field">
                    <label class="field__label" for="champ-<?= e($key) ?>">
                        <?= e($label) ?>
                    </label>

                    <?php if ($type === 'boolean') : ?>
                        <select class="field__input" id="champ-<?= e($key) ?>" name="reglages[<?= e($key) ?>]">
                            <option value="1"<?= $value === '1' ? ' selected' : '' ?>>Activé</option>
                            <option value="0"<?= $value !== '1' ? ' selected' : '' ?>>Désactivé</option>
                        </select>
                    <?php else : ?>
                        <input class="field__input" id="champ-<?= e($key) ?>" type="text"
                               name="reglages[<?= e($key) ?>]" value="<?= e($value) ?>">
                    <?php endif; ?>

                    <p class="field__hint"><code><?= e($key) ?></code></p>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <div class="form__actions">
        <button class="button button--primary" type="submit">Enregistrer</button>
    </div>
</form>
<?php $view->stop(); ?>
