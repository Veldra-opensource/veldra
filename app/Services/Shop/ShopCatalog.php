<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Shop;

use AtlasTorrent\Repositories\SettingRepository;

/**
 * Articles de la boutique et leurs tarifs.
 *
 * Séparé du service d'achat : décrire ce qui est en vente et exécuter une vente
 * sont deux responsabilités, et seule la première a besoin d'être lue par une
 * vue. Les prix viennent tous des réglages d'administration — aucun montant
 * n'est figé dans le code, sinon changer un tarif supposerait un déploiement.
 */
final class ShopCatalog
{
    public const UPLOAD = 'upload';
    public const INVITE = 'invite';
    public const FREELEECH_DAY = 'freeleech_day';
    public const FREELEECH_WEEK = 'freeleech_week';
    public const GIFT = 'gift';
    public const HIT_AND_RUN = 'hit_and_run';

    public const DAY = 86400;

    public function __construct(private readonly SettingRepository $settings)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->boolean('shop.enabled', true);
    }

    public function pointsPerGigabyte(): int
    {
        return max(1, $this->settings->integer('bonus.points_per_gb', 10));
    }

    public function inviteCost(): int
    {
        return max(1, $this->settings->integer('shop.invite_cost', 500));
    }

    public function inviteMax(): int
    {
        return max(0, $this->settings->integer('shop.invite_max', 3));
    }

    public function freeleechDayCost(): int
    {
        return max(1, $this->settings->integer('shop.freeleech_day_cost', 250));
    }

    public function freeleechWeekCost(): int
    {
        return max(1, $this->settings->integer('shop.freeleech_week_cost', 1200));
    }

    /**
     * Prix du rachat d'un Hit & Run expiré.
     *
     * Volontairement élevé : s'il coûtait moins que le seed qu'il remplace,
     * payer deviendrait plus rentable que partager.
     */
    public function hitAndRunCost(): int
    {
        return max(1, $this->settings->integer('shop.hnr_buyback_cost', 750));
    }

    public function giftEnabled(): bool
    {
        return $this->settings->boolean('shop.gift_enabled', true);
    }

    public function giftMinimum(): int
    {
        return max(1, $this->settings->integer('shop.gift_min', 50));
    }

    /**
     * Part retenue sur un don, en pourcentage.
     *
     * Sans retenue, deux comptes complices déplaceraient des points sans fin
     * pour concentrer un ratio sur l'un d'eux. La retenue rend l'aller-retour
     * perdant, ce qui suffit à décourager le procédé.
     */
    public function giftFeePercent(): int
    {
        return min(90, max(0, $this->settings->integer('shop.gift_fee_percent', 10)));
    }

    /**
     * Coût d'un article à quantité fixe.
     */
    public function costOf(string $article): int
    {
        return match ($article) {
            self::INVITE => $this->inviteCost(),
            self::FREELEECH_DAY => $this->freeleechDayCost(),
            self::FREELEECH_WEEK => $this->freeleechWeekCost(),
            self::HIT_AND_RUN => $this->hitAndRunCost(),
            default => 0,
        };
    }

    /**
     * Durée accordée par un article de freeleech, en secondes.
     */
    public function durationOf(string $article): int
    {
        return match ($article) {
            self::FREELEECH_DAY => self::DAY,
            self::FREELEECH_WEEK => 7 * self::DAY,
            default => 0,
        };
    }

    /**
     * Rayons de la boutique, prêts à l'affichage.
     *
     * @return list<array{id: string, name: string, description: string, cost: int, unit: string}>
     */
    public function shelves(): array
    {
        return [
            [
                'id' => self::UPLOAD,
                'name' => 'Upload crédité',
                'description' => 'Ajoute du volume envoyé à votre compteur de ratio. '
                    . 'Le crédit s’additionne à votre upload réel, il ne le remplace pas.',
                'cost' => $this->pointsPerGigabyte(),
                'unit' => 'par giga-octet',
            ],
            [
                'id' => self::FREELEECH_DAY,
                'name' => 'Freeleech 24 heures',
                'description' => 'Pendant 24 heures, rien de ce que vous téléchargez '
                    . 'n’est débité de votre ratio. S’applique à tous les torrents.',
                'cost' => $this->freeleechDayCost(),
                'unit' => 'une journée',
            ],
            [
                'id' => self::FREELEECH_WEEK,
                'name' => 'Freeleech 7 jours',
                'description' => 'Le même avantage, pour une semaine entière. '
                    . 'Un achat pendant une période en cours la prolonge.',
                'cost' => $this->freeleechWeekCost(),
                'unit' => 'sept jours',
            ],
            [
                'id' => self::INVITE,
                'name' => 'Invitation',
                'description' => 'Un code d’invitation à offrir. '
                    . 'Vous restez responsable de qui vous faites entrer.',
                'cost' => $this->inviteCost(),
                'unit' => 'une invitation',
            ],
        ];
    }
}
