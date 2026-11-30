<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Bencode;

use RuntimeException;

/**
 * Fichier .torrent illisible.
 *
 * Distinct des exceptions d'upload : ici le fichier est bien arrivé, c'est son
 * contenu qui ne tient pas debout.
 */
final class BencodeException extends RuntimeException
{
}
