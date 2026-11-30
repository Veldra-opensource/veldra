<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Repositories\DonationRepository;
use AtlasTorrent\Repositories\SiteStatisticsRepository;
use AtlasTorrent\Services\TrackerClient;

/**
 * Chiffres du site, pour l'administration.
 *
 * Uniquement des agrégats : combien de comptes, combien de torrents, combien
 * partagé. Jamais qui a fait quoi ni quand — la politique Zero Log vaut aussi
 * pour le staff, et un tableau de bord qui trahirait les habitudes des membres
 * serait pire qu'un tableau de bord absent.
 *
 * Les compteurs de pairs viennent du tracker quand il répond ; son silence n'est
 * pas une erreur, seulement une donnée manquante.
 */
final class StatisticsService
{
    public function __construct(
        private readonly SiteStatisticsRepository $stats,
        private readonly TrackerClient $tracker,
        private readonly DonationRepository $donations,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        return [
            'membres' => $this->membres(),
            'catalogue' => $this->catalogue(),
            'communaute' => $this->communaute(),
            'tracker' => $this->tracker(),
            'parCategorie' => $this->parCategorie(),
            'inscriptions' => $this->inscriptionsParMois(),
            'torrentsParMois' => $this->torrentsParMois(),
            'dons' => $this->dons(),
        ];
    }

    /**
     * Dons réellement encaissés : montants agrégés, jamais qui a donné quoi.
     *
     * Les sommes sont en centimes jusqu'à la vue — diviser trop tôt ferait
     * traîner des flottants dans des additions qui doivent rester exactes.
     *
     * @return array{total: int, donateurs: int, mois: int, en_attente: int, parMoyen: array<int, array<string, mixed>>, parMois: array<int, array<string, mixed>>}
     */
    private function dons(): array
    {
        return [
            'total' => $this->donations->totalCollected(),
            'donateurs' => $this->donations->donorCount(),
            'mois' => $this->donations->collectedSince(date('Y-m-01 00:00:00')),
            'en_attente' => $this->donations->countPendingManual(),
            'parMoyen' => $this->donations->collectedByMethod(),
            'parMois' => $this->donations->collectedByMonth(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function membres(): array
    {
        $row = $this->stats->memberCounts();

        return array_map(static fn (mixed $v): int => (int) $v, $row ?? []);
    }

    /**
     * @return array<string, int|string>
     */
    private function catalogue(): array
    {
        $row = $this->stats->catalogueCounts();

        $ratioRow = $this->stats->averageRatio();

        return [
            'en_ligne' => (int) ($row['en_ligne'] ?? 0),
            'en_attente' => (int) ($row['en_attente'] ?? 0),
            'retires' => (int) ($row['retires'] ?? 0),
            'exclusivites' => (int) ($row['exclusivites'] ?? 0),
            'freeleech' => (int) ($row['freeleech'] ?? 0),
            'avec_seeders' => (int) ($row['avec_seeders'] ?? 0),
            'volume' => (int) ($row['volume'] ?? 0),
            'ratio_moyen' => (float) ($ratioRow['ratio_moyen'] ?? 0.0),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function communaute(): array
    {
        $compte = fn (string $table): int => $this->stats->countRows($table);

        return [
            'sujets' => $compte('forum_topics'),
            'messages_forum' => $compte('forum_posts'),
            'teams' => $compte('teams'),
            'commentaires' => $compte('torrent_comments'),
        ];
    }

    /**
     * @return array{disponible: bool, users: int, torrents: int, peers: int}
     */
    private function tracker(): array
    {
        $stats = $this->tracker->stats();

        return [
            'disponible' => $stats !== [],
            'users' => (int) ($stats['users'] ?? 0),
            'torrents' => (int) ($stats['torrents'] ?? 0),
            'peers' => (int) ($stats['peers'] ?? 0),
        ];
    }

    /**
     * Répartition du catalogue, pour voir ce que le site est devenu.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parCategorie(): array
    {
        return $this->stats->byCategory();
    }

    /**
     * Ajouts de torrents par mois sur les douze derniers mois.
     *
     * Même granularité mensuelle que les inscriptions — la courbe dit si le
     * catalogue grandit, elle ne dit pas qui a uploadé quoi.
     *
     * @return array<int, array<string, mixed>>
     */
    private function torrentsParMois(): array
    {
        return $this->stats->torrentsByMonth();
    }

    /**
     * Inscriptions des douze derniers mois.
     *
     * Un agrégat par mois, jamais une date individuelle : la courbe dit si la
     * communauté grandit, elle ne dit pas qui est arrivé quand.
     *
     * @return array<int, array<string, mixed>>
     */
    private function inscriptionsParMois(): array
    {
        return $this->stats->signupsByMonth();
    }
}
