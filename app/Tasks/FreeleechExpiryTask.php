<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Services\Staff\ModerationLogService;
use AtlasTorrent\Services\TrackerSyncService;

/**
 * Lève le freeleech dont l'échéance est passée.
 *
 * Le freeleech coché au dépôt vaut désormais un temps borné. Sans ce passage,
 * l'échéance serait une donnée décorative : le drapeau resterait posé en base,
 * et surtout le tracker continuerait de ne rien décompter — c'est lui qui
 * décide à chaque annonce, le site ne fait que l'en informer.
 *
 * Le freeleech posé par le staff n'a pas d'échéance et n'est pas concerné.
 * Celui de la tâche de sauvetage non plus : il se lève quand l'essaim se
 * rétablit, pas quand l'horloge tourne.
 */
final class FreeleechExpiryTask implements Task
{
    public function __construct(
        private readonly TorrentRepository $torrents,
        private readonly TrackerSyncService $tracker,
        private readonly ModerationLogService $log,
    ) {
    }

    public function name(): string
    {
        return 'freeleech-expiry';
    }

    public function interval(): int
    {
        return 15;
    }

    public function run(): string
    {
        $expires = $this->torrents->freeleechExpired();

        if ($expires === []) {
            return 'Aucun freeleech arrivé à échéance.';
        }

        $leves = 0;

        foreach ($expires as $torrent) {
            $this->torrents->expireFreeleech($torrent['id']);

            // L'ordre importe peu, mais l'oubli, lui, se paie : un torrent
            // levé côté site et resté freeleech côté tracker continuerait
            // d'être téléchargé gratuitement sans que rien ne le montre.
            $this->tracker->registerTorrent(
                $torrent['info_hash'],
                $torrent['id'],
                false,
                $torrent['is_public'],
            );

            $this->log->record(
                null,
                'torrent.freeleech_expired',
                'torrent',
                $torrent['id'],
                sprintf('Freeleech de publication échu sur « %s »', $torrent['title']),
            );

            ++$leves;
        }

        return sprintf('%d freeleech levé(s) à échéance', $leves);
    }
}
