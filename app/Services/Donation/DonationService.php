<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Donation;

use AtlasTorrent\Repositories\DonationOfferRepository;
use AtlasTorrent\Repositories\DonationRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Services\Donation\StripeClient;

/**
 * Page Donation : moyens d'information (PayPal, virement, crypto) et
 * boutique d'offres réelles (carte automatisée via Stripe, crypto/virement
 * validés par le staff).
 *
 * L'administrateur saisit les moyens de don qu'il accepte ; cette classe se
 * borne à les relire et à ne présenter que ceux réellement activés et
 * renseignés — un moyen coché sans coordonnée ne s'affiche pas, il induirait
 * en erreur.
 */
final class DonationService
{
    public function __construct(
        private readonly SettingRepository $settings,
        private readonly DonationOfferRepository $offers,
        private readonly StripeClient $stripe,
        private readonly DonationRepository $donations,
    ) {
    }

    /**
     * Objectif de financement du mois en cours.
     *
     * Le montant atteint est recalculé à chaque affichage depuis les dons
     * validés du mois : il n'existe aucun compteur à tenir à jour, donc rien
     * qui puisse se désynchroniser d'un remboursement ou d'un rejet.
     *
     * @return array{label: string, target: int, current: int, percent: int}|null
     */
    public function goal(): ?array
    {
        if (!$this->settings->boolean('donation.goal_enabled', false)) {
            return null;
        }

        $target = $this->settings->integer('donation.goal_target_cents', 0);

        if ($target <= 0) {
            return null;
        }

        $current = $this->donations->collectedSince(date('Y-m-01 00:00:00'));

        return [
            'label' => trim((string) ($this->settings->value('donation.goal_label') ?? '')),
            'target' => $target,
            'current' => $current,
            // Plafonné à 100 : une barre qui déborde de sa gouttière se lit mal,
            // et le montant chiffré dit déjà le dépassement.
            'percent' => (int) min(100, round($current / $target * 100)),
        ];
    }

    public function enabled(): bool
    {
        return $this->settings->boolean('donation.enabled', false);
    }

    /**
     * Carte activée à la fois côté site (réglage) et côté déploiement
     * (clé secrète en .env) : l'un sans l'autre ne doit rien proposer, plutôt
     * qu'échouer au moment de payer.
     */
    public function cardEnabled(): bool
    {
        return $this->settings->boolean('donation.stripe_enabled', false) && $this->stripe->enabled();
    }

    /**
     * Offres actives de la boutique de dons, prêtes pour l'affichage.
     *
     * @return array<int, array<string, mixed>>
     */
    public function offers(): array
    {
        return $this->offers->activeOrdered();
    }

    /**
     * @return array{intro: string, paypal: array{link: string}|null, bank: array{holder: string, iban: string, bic: string}|null, crypto: array<string, string>|null, platform: array{name: string, link: string}|null}
     */
    public function configuration(): array
    {
        $paypal = null;

        if ($this->settings->boolean('donation.paypal_enabled', false)) {
            $link = trim((string) ($this->settings->value('donation.paypal_link') ?? ''));

            if ($link !== '') {
                $paypal = ['link' => $link];
            }
        }

        $bank = null;

        if ($this->settings->boolean('donation.bank_enabled', false)) {
            $iban = trim((string) ($this->settings->value('donation.bank_iban') ?? ''));

            if ($iban !== '') {
                $bank = [
                    'holder' => trim((string) ($this->settings->value('donation.bank_holder') ?? '')),
                    'iban' => $iban,
                    'bic' => trim((string) ($this->settings->value('donation.bank_bic') ?? '')),
                ];
            }
        }

        $crypto = null;

        if ($this->settings->boolean('donation.crypto_enabled', false)) {
            $adresses = [
                'btc' => trim((string) ($this->settings->value('donation.crypto_btc') ?? '')),
                'eth' => trim((string) ($this->settings->value('donation.crypto_eth') ?? '')),
                'usdt' => trim((string) ($this->settings->value('donation.crypto_usdt') ?? '')),
                'ltc' => trim((string) ($this->settings->value('donation.crypto_ltc') ?? '')),
                'xmr' => trim((string) ($this->settings->value('donation.crypto_xmr') ?? '')),
            ];

            $adresses = array_filter($adresses, static fn (string $a): bool => $a !== '');

            if ($adresses !== []) {
                $crypto = $adresses;
            }
        }

        $platform = null;

        if ($this->settings->boolean('donation.platform_enabled', false)) {
            $link = trim((string) ($this->settings->value('donation.platform_link') ?? ''));
            $nom = trim((string) ($this->settings->value('donation.platform_name') ?? ''));

            if ($link !== '' && $nom !== '') {
                $platform = ['name' => $nom, 'link' => $link];
            }
        }

        return [
            'intro' => trim((string) ($this->settings->value('donation.intro') ?? '')),
            'paypal' => $paypal,
            'bank' => $bank,
            'crypto' => $crypto,
            'platform' => $platform,
        ];
    }
}
