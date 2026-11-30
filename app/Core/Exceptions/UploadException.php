<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

/**
 * Échec d'un dépôt de fichier, destiné à l'utilisateur.
 *
 * Statut 422 : la saisie (le fichier) est refusée sans être une panne. Le
 * message ne contient jamais de chemin serveur ni de détail interne.
 *
 * Non finale : le refus pour doublon (DuplicateTorrentException) l'étend pour
 * porter l'identité de la publication existante.
 */
class UploadException extends HttpException
{
    public function __construct(string $message = 'Fichier refusé.')
    {
        parent::__construct(422, $message);
    }
}
