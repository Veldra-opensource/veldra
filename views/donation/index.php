<?php

declare(strict_types=1);

/**
 * Donation — Refait intégralement.
 *
 * Design : cartes flottantes avec glassmorphism, animations fluides,
 * thème protection Hit & Run avec boucliers visuels.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{intro: string, paypal: array{link: string}|null, bank: array{holder: string, iban: string, bic: string}|null, crypto: array<string, string>|null, platform: array{name: string, link: string}|null} $donation
 * @var array<int, array<string, mixed>> $offers
 * @var bool $cardEnabled
 * @var array{label: string, target: int, current: int, percent: int}|null $goal
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

// Filter offers by type
$protectionOffers = array_filter($offers, static fn (array $o): bool => in_array($o['reward_type'], ['hr_immunity_days', 'hr_and_freeleech'], true));
$freeleechOffers = array_filter($offers, static fn (array $o): bool => $o['reward_type'] === 'freeleech_days');

// Sort by price
usort($protectionOffers, static fn (array $a, array $b): int => $a['price_cents'] <=> $b['price_cents']);
usort($freeleechOffers, static fn (array $a, array $b): int => $a['price_cents'] <=> $b['price_cents']);

// Trust badges
$trustBadges = [
    ['icon' => 'lock', 'text' => 'Aucune donnée bancaire sur le site'],
    ['icon' => 'check', 'text' => 'Crypto et virement vérifiés à la main'],
    ['icon' => 'shield', 'text' => 'Aucun avantage ne contourne les règles'],
];
?>

<!-- HERO -->
<section class="donation-hero">
    <!-- Dragon decoratif -->
    <?= $view->include('partials.dragon') ?>

    <!-- Orbs animees -->
    <div class="donation-hero__orbs" aria-hidden="true">
        <div class="donation-hero__orb donation-hero__orb--1"></div>
        <div class="donation-hero__orb donation-hero__orb--2"></div>
        <div class="donation-hero__orb donation-hero__orb--3"></div>
    </div>

    <div class="donation-hero__content">
        <div class="donation-hero__badge">
            <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            Protection Hit & Run
        </div>

        <h1 class="donation-hero__title">
            Seedez en paix.<br>
            Téléchargez sans crainte.
        </h1>

        <p class="donation-hero__subtitle">
            Achetez votre immunité et téléchargez librement.
            Pas de stress, pas de sanction — juste le tracker.
        </p>

        <a href="#protection" class="donation-hero__cta">
            Voir les protections
            <svg viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
        </a>
    </div>
</section>

<!-- PROTECTION SECTION -->
<section class="donation-protection" id="protection">
    <header class="donation-protection__header">
        <div class="donation-protection__eyebrow">
            <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            Immunité Hit & Run
        </div>
        <h2 class="donation-protection__title">Choisissez votre protection</h2>
        <p class="donation-protection__desc">
            Téléchargez sans crainte. Votre immunité s'active automatiquement après l'achat.
        </p>
    </header>

    <?php if ($protectionOffers !== []) : ?>
    <div class="donation-shields">
        <?php foreach ($protectionOffers as $offer) : ?>
            <?= $view->include('partials.donation_card', ['offer' => $offer, 'csrfToken' => $csrfToken]) ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($freeleechOffers !== []) : ?>
    <section class="donation-protection donation-protection--freeleech" id="freeleech">
        <header class="donation-protection__header">
            <div class="donation-protection__eyebrow">
                <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                Freeleech
            </div>
            <h2 class="donation-protection__title">Téléchargez sans compter</h2>
            <p class="donation-protection__desc">
                Votre ratio ne bouge pas pendant la durée de votre freeleech.
            </p>
        </header>

        <div class="donation-shields">
            <?php foreach ($freeleechOffers as $offer) : ?>
                <?= $view->include('partials.donation_card', ['offer' => $offer, 'csrfToken' => $csrfToken]) ?>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Goal (if any) -->
    <?php if ($goal !== null) : ?>
        <?php
        $goalCurrent = number_format($goal['current'] / 100, 0, ',', ' ');
        $goalTarget = number_format($goal['target'] / 100, 0, ',', ' ');
        ?>
        <div class="donation-goal-minimal">
            <div class="donation-goal-minimal__header">
                <span class="donation-goal-minimal__label">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    Objectif du mois
                </span>
                <span class="donation-goal-minimal__percent"><?= e($goal['percent']) ?> %</span>
            </div>
            <p class="donation-goal-minimal__numbers">
                <strong><?= e($goalCurrent) ?> €</strong> <span>/ <?= e($goalTarget) ?> €</span>
            </p>
            <div class="donation-goal-minimal__bar">
                <span class="donation-goal-minimal__fill" data-progress="<?= e($goal['percent']) ?>%"></span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Trust badges -->
    <div class="donation-trust">
        <?php foreach ($trustBadges as $badge) : ?>
            <div class="donation-trust__item">
                <svg viewBox="0 0 24 24">
                    <?php if ($badge['icon'] === 'lock') : ?>
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    <?php elseif ($badge['icon'] === 'check') : ?>
                        <polyline points="20 6 9 17 4 12"/>
                    <?php else : ?>
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    <?php endif; ?>
                </svg>
                <?= e($badge['text']) ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- OTHER METHODS -->
<?php
$hasOtherMethods = $donation['paypal'] !== null || $donation['bank'] !== null || $donation['crypto'] !== null || $donation['platform'] !== null;
?>
<?php if ($hasOtherMethods) : ?>
<section class="donation-other">
    <header class="donation-other__header">
        <h2 class="donation-other__title">Soutenez autrement</h2>
        <p class="donation-other__desc">D'autres moyens de nous aider</p>
    </header>

    <div class="donation-methods">
        <?php if ($donation['paypal'] !== null) : ?>
            <a href="<?= e($donation['paypal']['link']) ?>" class="donation-method" target="_blank" rel="noopener noreferrer">
                <div class="donation-method__icon">
                    <svg viewBox="0 0 24 24"><path d="M21 4H3a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h18a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1z"/><path d="M3 10h18"/></svg>
                </div>
                <div class="donation-method__info">
                    <p class="donation-method__name">PayPal</p>
                    <p class="donation-method__detail">Don ponctuel rapide</p>
                </div>
            </a>
        <?php endif; ?>

        <?php if ($donation['platform'] !== null) : ?>
            <a href="<?= e($donation['platform']['link']) ?>" class="donation-method" target="_blank" rel="noopener noreferrer">
                <div class="donation-method__icon">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>
                </div>
                <div class="donation-method__info">
                    <p class="donation-method__name"><?= e($donation['platform']['name']) ?></p>
                    <p class="donation-method__detail">Plateforme externe</p>
                </div>
            </a>
        <?php endif; ?>

        <?php if ($donation['bank'] !== null) : ?>
            <div class="donation-method">
                <div class="donation-method__icon">
                    <svg viewBox="0 0 24 24"><line x1="3" y1="22" x2="21" y2="22"/><line x1="6" y1="18" x2="6" y2="11"/><line x1="10" y1="18" x2="10" y2="11"/><line x1="14" y1="18" x2="14" y2="11"/><line x1="18" y1="18" x2="18" y2="11"/><polygon points="12 2 20 7 4 7"/></svg>
                </div>
                <div class="donation-method__info">
                    <p class="donation-method__name">Virement bancaire</p>
                    <p class="donation-method__detail">IBAN: <?= e($donation['bank']['iban']) ?></p>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($donation['crypto'] !== null) : ?>
            <?php foreach ($donation['crypto'] as $crypto => $address) : ?>
                <?php
                $cryptoLabels = [
                    'btc' => 'Bitcoin',
                    'eth' => 'Ethereum',
                    'usdt' => 'USDT',
                    'ltc' => 'Litecoin',
                    'xmr' => 'Monero',
                ];
                ?>
                <div class="donation-method">
                    <div class="donation-method__icon">
                        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    </div>
                    <div class="donation-method__info">
                        <p class="donation-method__name"><?= e($cryptoLabels[$crypto] ?? strtoupper($crypto)) ?></p>
                        <p class="donation-method__detail donation-method__detail--address"><?= e($address) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<!-- MODAL (hidden, triggered by forms) -->
<dialog class="donation-modal-new" data-donation-modal aria-labelledby="modal-title">
    <div class="donation-modal-new__header">
        <div class="donation-modal-new__icon">
            <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </div>
        <h2 class="donation-modal-new__title" id="modal-title">Confirmer le don</h2>
        <p class="donation-modal-new__subtitle">Vous êtes sur le point de soutenir Veldra</p>
    </div>

    <dl class="donation-modal-new__summary">
        <div class="donation-modal-new__row">
            <dt>Offre</dt>
            <dd data-modal-offer>—</dd>
        </div>
        <div class="donation-modal-new__row">
            <dt>Protection</dt>
            <dd data-modal-duration>—</dd>
        </div>
        <div class="donation-modal-new__row donation-modal-new__row--total">
            <dt>Total</dt>
            <dd data-modal-amount>—</dd>
        </div>
    </dl>

    <div class="donation-modal-new__methods" data-modal-methods>
        <p class="donation-modal-new__methods-label">Moyen de paiement</p>
        <?php if ($cardEnabled) : ?>
        <label class="donation-modal-new__method">
            <input type="radio" name="method" value="card" checked>
            <span>
                <strong>Carte bancaire</strong>
                <small>Paiement sécurisé Stripe</small>
            </span>
        </label>
        <?php endif; ?>
        <?php if ($donation['bank'] !== null) : ?>
        <label class="donation-modal-new__method">
            <input type="radio" name="method" value="bank">
            <span>
                <strong>Virement bancaire</strong>
                <small>Validation manuelle par le staff</small>
            </span>
        </label>
        <?php endif; ?>
        <?php if ($donation['crypto'] !== null) : ?>
        <label class="donation-modal-new__method">
            <input type="radio" name="method" value="crypto">
            <span>
                <strong>Crypto-monnaie</strong>
                <small>Validation manuelle par le staff</small>
            </span>
        </label>
        <?php endif; ?>
    </div>

    <p class="donation-modal-new__none" data-modal-none hidden>
        Aucun moyen de paiement n'est configuré pour le moment. Revenez plus tard.
    </p>

    <div class="donation-modal-new__actions">
        <button class="button button--ghost" type="button" data-modal-close>Annuler</button>
        <button class="button button--primary" type="button" data-modal-confirm>Confirmer</button>
    </div>
</dialog>

<?php $view->stop(); ?>

<?php $view->start('scripts'); ?>
<script src="<?= e(asset('/assets/js/dragon.js')) ?>" type="module"></script>
<?php $view->stop(); ?>
