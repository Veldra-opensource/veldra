<?php

declare(strict_types=1);

/**
 * Carte d'offre de la boutique de dons — réutilisée par les sections
 * Protection et Freeleech de la page donation.
 *
 * @var array<string, mixed> $offer
 * @var string $csrfToken
 */

$prix = (int) $offer['price_cents'] / 100;
$days = (int) $offer['reward_value'];
$rewardType = $offer['reward_type'];
$isProtection = $rewardType === 'hr_immunity_days';
$isFreeleech = $rewardType === 'freeleech_days';
$isCombo = $rewardType === 'hr_and_freeleech';
$durationLabel = $days === 1 ? '24 heures' : ($days < 7 ? $days . ' jours' : '30 jours');

if ($isProtection) {
    $iconSvg = '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>';
    $iconClass = 'donation-shield__icon--protection';
} elseif ($isFreeleech) {
    $iconSvg = '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>';
    $iconClass = 'donation-shield__icon--freeleech';
} else {
    $iconSvg = '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>';
    $iconClass = 'donation-shield__icon--combo';
}
?>
<article class="donation-shield" data-offer-name="<?= e($offer['name']) ?>">
    <div class="donation-shield__icon <?= $iconClass ?>">
        <svg viewBox="0 0 24 24"><?= $iconSvg ?></svg>
    </div>

    <p class="donation-shield__duration"><?= e($durationLabel) ?></p>
    <p class="donation-shield__price"><?= e(number_format($prix, 0, ',', ' ')) ?><span>€</span></p>
    <p class="donation-shield__desc">
        <?php if ($isProtection) : ?>
        Immunité Hit & Run. Pas de seed requis.
        <?php elseif ($isFreeleech) : ?>
        Freeleech. Download sans ratio.
        <?php else : ?>
        H&R + Freeleech combo.
        <?php endif; ?>
    </p>

    <ul class="donation-shield__features">
        <?php if ($isProtection) : ?>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Pas de seed requis</li>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Pas d'avertissement H&R</li>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Aucune restriction</li>
        <?php if ($days >= 7) : ?>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Protection continue</li>
        <?php endif; ?>
        <?php elseif ($isFreeleech) : ?>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Download sans ratio</li>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Upload non crédité</li>
        <?php if ($days >= 7) : ?>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Freeleech continu</li>
        <?php endif; ?>
        <?php else : // Combo ?>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Pas de seed requis</li>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Pas d'avertissement H&R</li>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Freeleech activé</li>
        <?php if ($days >= 7) : ?>
        <li><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>Combo continue</li>
        <?php endif; ?>
        <?php endif; ?>
    </ul>

    <form method="post" action="/donation/checkout" class="donation-shield__form">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="offer_id" value="<?= e($offer['id']) ?>">
        <button type="submit" class="donation-shield__btn">
            Acheter — <?= e(number_format($prix, 2, ',', ' ')) ?> €
        </button>
    </form>
</article>