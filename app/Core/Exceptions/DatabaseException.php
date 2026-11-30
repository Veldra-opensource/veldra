<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Exceptions;

use RuntimeException;

/**
 * Erreur de base de données.
 *
 * Enveloppe les PDOException pour que le détail (requête, schéma, identifiants)
 * ne remonte jamais jusqu'à la réponse HTTP.
 */
final class DatabaseException extends RuntimeException
{
}
