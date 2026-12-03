<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;

/**
 * Compteurs agrégés de l'application mobile, critères des succès.
 *
 * Un total par membre et par mesure, sans date ni détail : ce n'est pas un
 * historique (Zero Log), seulement de quoi savoir qu'un palier est franchi.
 */
final class MobileCounterRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Ajoute un à la mesure et retourne le nouveau total.
     */
    public function increment(int $userId, string $metric): int
    {
        $this->connection->execute(
            'INSERT INTO `mobile_counters` (`user_id`, `metric`, `value`) VALUES (:id, :metric, 1)
             ON DUPLICATE KEY UPDATE `value` = `value` + 1',
            ['id' => $userId, 'metric' => $metric],
        );

        return (int) $this->connection->scalar(
            'SELECT `value` FROM `mobile_counters` WHERE `user_id` = :id AND `metric` = :metric',
            ['id' => $userId, 'metric' => $metric],
        );
    }
}
