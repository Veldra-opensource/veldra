<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torrent;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\TorrentPublishRepository;
use AtlasTorrent\Services\HitAndRunService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Staff\ModerationLogService;
use AtlasTorrent\Services\TrackerClient;

/**
 * Retrait d'une publication du catalogue, ou désengagement de son auteur
 * quand d'autres la seedent encore.
 */
final class TorrentRemovalService
{
    public function __construct(
        private readonly TorrentPublishRepository $publications,
        private readonly PermissionService $permissions,
        private readonly ModerationLogService $log,
        private readonly ?HitAndRunService $hitAndRuns = null,
        private readonly ?TrackerClient $tracker = null,
    ) {
    }

    /**
     * Retire une publication du catalogue.
     *
     * Marquée retirée plutôt que supprimée : les commentaires, les favoris et
     * l'historique de partage y sont rattachés, et les effacer amputerait le
     * travail d'autres membres. Le tracker, lui, cesse de l'annoncer.
     *
     * Un uploader qui retire **sa** publication alors que d'autres la seedent
     * ne la retire pas pour eux : elle reste au catalogue (le but est de
     * garder la release quoi qu'il arrive tant que quelqu'un la partage) et il
     * se désengage seulement — plus responsable, plus modifiable. Elle ne
     * tombe que si plus personne ne la seede. Le staff, lui, retire toujours
     * complètement : c'est une décision de modération.
     *
     * @return array{retired: bool, kept: bool, seeders: int} `retired` est
     *         vrai quand la publication quitte le catalogue ; `kept` vrai
     *         quand elle reste (désengagement). `seeders` donne le nombre de
     *         pairs qui la partageaient à l'instant de la décision.
     * @throws ForbiddenException|NotFoundException
     */
    public function remove(int $torrentId, int $userId): array
    {
        $torrent = $this->publications->find($torrentId) ?? throw new NotFoundException();

        // Retirer la publication d'autrui demande `torrent.delete` ; la sienne
        // suffit avec `torrent.edit_own`, tant qu'elle n'a pas encore vécu.
        $sien = (int) $torrent['uploader_id'] === $userId;
        $autorise = $this->permissions->has($userId, 'torrent.delete')
            || ($sien && $this->permissions->has($userId, 'torrent.edit_own'));

        if (!$autorise) {
            throw new ForbiddenException('Vous ne pouvez pas retirer cette publication.');
        }

        // Un uploader désengagé a rendu la main : la fiche appartient à la
        // modération, seul le staff peut la retirer.
        if ($sien
            && ($torrent['uploader_retired_at'] ?? null) !== null
            && !$this->permissions->has($userId, 'torrent.delete')
        ) {
            throw new ForbiddenException('Vous ne pouvez pas retirer cette publication.');
        }

        $seeders = (int) ($torrent['seeders'] ?? 0);

        // Désengagement : l'auteur retire sa main alors que d'autres seedent
        // encore. Le torrent reste actif et annoncé ; seul le lien d'auteur
        // tombe. Le staff passe avant : `torrent.delete` retire toujours.
        if ($sien
            && !$this->permissions->has($userId, 'torrent.delete')
            && (string) $torrent['status'] === 'active'
            && $this->othersSeed($torrent, $torrentId, $userId)
        ) {
            $this->publications->retireUploader($torrentId);

            $this->log->record(
                $userId,
                'torrent.uploader_retired',
                'torrent',
                $torrentId,
                sprintf(
                    'Désengagement de « %s » — conservé, encore seedé',
                    (string) ($torrent['title'] ?? ''),
                ),
            );

            return ['retired' => false, 'kept' => true, 'seeders' => $seeders];
        }

        $this->publications->setStatus($torrentId, 'removed');

        // Un torrent retiré n'est plus annoncé : ses obligations en cours
        // deviennent impossibles à tenir, les annuler évite un faux positif
        // (une dette expirée qu'aucun seed ne pouvait éviter).
        $this->hitAndRuns?->cancelForTorrent($torrentId);

        $this->log->record(
            $userId,
            'torrent.removed',
            'torrent',
            $torrentId,
            sprintf('Retrait de « %s »', (string) ($torrent['title'] ?? '')),
        );

        return ['retired' => true, 'kept' => false, 'seeders' => $seeders];
    }

    /**
     * Quelqu'un d'autre que l'auteur seede-t-il encore la publication ?
     *
     * Le compteur `seeders` inclut l'auteur lui-même : seul seeder, il ferait
     * conserver « par la communauté » un torrent que personne d'autre ne
     * partage, mort dès qu'il coupe son client. Son propre seed est donc
     * retiré du compte quand le tracker le confirme. Tracker muet : sans
     * preuve, on exige qu'au moins un membre ait fini le téléchargement.
     *
     * @param array<string, mixed> $torrent
     */
    private function othersSeed(array $torrent, int $torrentId, int $uploaderId): bool
    {
        $seeders = (int) ($torrent['seeders'] ?? 0);

        if ($seeders <= 0) {
            return false;
        }

        $uploaderSeed = $this->tracker?->seedStatus($torrentId, $uploaderId) ?? TrackerClient::SEED_INCONNU;

        return match ($uploaderSeed) {
            TrackerClient::SEED_ACTIF => $seeders > 1,
            TrackerClient::SEED_ABSENT => true,
            default => (int) ($torrent['times_completed'] ?? 0) > 0,
        };
    }
}
