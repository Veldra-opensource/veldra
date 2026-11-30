<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Donation;

use AtlasTorrent\Services\PublicUrl;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Repositories\DonationOfferRepository;
use AtlasTorrent\Repositories\DonationRepository;

/**
 * Parcours de don d'un membre : choisir une offre, payer, recevoir l'avantage.
 *
 * Deux issues possibles à la création :
 *   - carte : une session Stripe Checkout est ouverte, le membre est redirigé
 *     hors du site pour payer — aucune donnée bancaire ne transite ici ;
 *   - crypto / virement : le don reste en attente, affiché avec les
 *     coordonnées déjà configurées (DonationService), jusqu'à la validation
 *     du staff (DonationStaffService).
 */
final class DonationCheckoutService
{
    public function __construct(
        private readonly Config $config,
        private readonly DonationOfferRepository $offers,
        private readonly DonationRepository $donations,
        private readonly StripeClient $stripe,
        private readonly ?PublicUrl $publicUrlService = null,
    ) {
    }

    /**
     * @return array{ok: bool, message: string, redirect?: string}
     */
    public function start(int $userId, int $offerId, string $method, ?int $customAmountCents): array
    {
        $offer = $this->offers->find($offerId);

        if ($offer === null || (int) $offer['is_active'] !== 1) {
            return $this->refus('Cette offre n’est plus disponible.');
        }

        if (!in_array($method, [DonationRepository::METHOD_CARD, DonationRepository::METHOD_CRYPTO, DonationRepository::METHOD_BANK], true)) {
            return $this->refus('Moyen de paiement inconnu.');
        }

        $minimum = (int) $offer['price_cents'];
        $amount = (int) $offer['allow_custom_amount'] === 1 || (bool) $offer['allow_custom_amount']
            ? max($minimum, (int) ($customAmountCents ?? 0))
            : $minimum;

        if ($amount < $minimum) {
            return $this->refus('Le montant minimum n’est pas atteint.');
        }

        return $method === DonationRepository::METHOD_CARD
            ? $this->startCard($userId, $offer, $amount)
            : $this->startManual($userId, $offer, $amount, $method);
    }

    /**
     * @param array<string, mixed> $offer
     * @return array{ok: bool, message: string, redirect?: string}
     */
    private function startCard(int $userId, array $offer, int $amountCents): array
    {
        if (!$this->stripe->enabled()) {
            return $this->refus('Le paiement par carte n’est pas disponible pour le moment.');
        }

        $donationId = $this->donations->create($userId, (int) $offer['id'], $amountCents, DonationRepository::METHOD_CARD);

        $baseUrl = $this->publicUrl();

        $session = $this->stripe->createCheckoutSession([
            'mode' => 'payment',
            'client_reference_id' => (string) $donationId,
            'success_url' => $baseUrl . '/donation/succes?don=' . $donationId,
            'cancel_url' => $baseUrl . '/donation/annule?don=' . $donationId,
            'line_items' => [
                [
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower((string) $offer['currency']),
                        'unit_amount' => $amountCents,
                        'product_data' => [
                            'name' => (string) $offer['name'],
                        ],
                    ],
                ],
            ],
        ]);

        if ($session === null) {
            $this->donations->markCancelled($donationId);

            return $this->refus('Le paiement n’a pas pu démarrer. Réessayez dans un instant.');
        }

        $this->donations->attachStripeSession($donationId, $session['id']);

        return ['ok' => true, 'message' => 'Redirection vers le paiement…', 'redirect' => $session['url']];
    }

    /**
     * @param array<string, mixed> $offer
     * @return array{ok: bool, message: string}
     */
    private function startManual(int $userId, array $offer, int $amountCents, string $method): array
    {
        $this->donations->create($userId, (int) $offer['id'], $amountCents, $method);

        return [
            'ok' => true,
            'message' => 'Don enregistré. Suivez les coordonnées affichées, un membre du staff validera votre don après réception.',
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function refus(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }

    /**
     * Adresse publique du site : jamais une IP (voir PublicUrl).
     */
    private function publicUrl(): string
    {
        return ($this->publicUrlService ?? new PublicUrl($this->config))->base();
    }
}
