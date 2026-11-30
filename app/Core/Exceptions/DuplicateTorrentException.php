<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

/**
 * Refus d'un dépôt identique à une publication existante.
 *
 * Porte l'identifiant et le titre de l'existant : le contrôleur peut diriger
 * le membre vers la fiche — ou vers la procédure « ajouter le tracker à son
 * client » — au lieu de le laisser devant un simple refus.
 */
final class DuplicateTorrentException extends UploadException
{
    public function __construct(
        private readonly int $torrentId,
        private readonly string $title,
        private readonly string $status = 'active',
        string $message = 'Ce torrent existe déjà sur le site.',
    ) {
        parent::__construct($message);
    }

    public function torrentId(): int
    {
        return $this->torrentId;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function torrentStatus(): string
    {
        return $this->status;
    }
}
