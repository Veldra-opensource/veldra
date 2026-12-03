<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;

/**
 * État de la roue de la fortune : une seule ligne par membre.
 *
 * Les dates sont celles de la base (CURDATE) : la limite d'un tour par jour
 * ne doit pas dépendre de l'heure de PHP, qui peut différer de celle de MySQL.
 */
final class MobileWheelRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{spun_today: bool, streak: int, spins: int, seconds_left: int}
     */
    public function state(int $userId): array
    {
        $ligne = $this->connection->selectOne(
            'SELECT `last_spin_on` = CURDATE() AS `today`,
                    `last_spin_on` >= CURDATE() - INTERVAL 1 DAY AS `alive`,
                    `streak`, `spins`,
                    TIMESTAMPDIFF(SECOND, NOW(), CURDATE() + INTERVAL 1 DAY) AS `left`
             FROM `mobile_wheel` WHERE `user_id` = :id',
            ['id' => $userId],
        );

        if ($ligne === null) {
            return ['spun_today' => false, 'streak' => 0, 'spins' => 0, 'seconds_left' => 0];
        }

        $today = (bool) $ligne['today'];

        return [
            'spun_today' => $today,
            // Une série interrompue (pas de tour hier ni aujourd'hui) vaut zéro.
            'streak' => (bool) $ligne['alive'] ? (int) $ligne['streak'] : 0,
            'spins' => (int) $ligne['spins'],
            'seconds_left' => $today ? max(0, (int) $ligne['left']) : 0,
        ];
    }

    /**
     * Réserve le tour du jour.
     *
     * Atomique sans verrou : l'insertion ou la mise à jour ne touche une ligne
     * que si aucun tour n'a eu lieu aujourd'hui. Deux requêtes simultanées ne
     * peuvent donc pas obtenir chacune un tour.
     *
     * @return array{streak: int, spins: int}|null Null si le tour du jour est déjà pris.
     */
    public function claimToday(int $userId): ?array
    {
        $insere = $this->connection->execute(
            'INSERT IGNORE INTO `mobile_wheel` (`user_id`, `last_spin_on`, `streak`, `spins`)
             VALUES (:id, CURDATE(), 1, 1)',
            ['id' => $userId],
        );

        if ($insere === 0) {
            $modifie = $this->connection->execute(
                'UPDATE `mobile_wheel`
                 SET `streak` = IF(`last_spin_on` = CURDATE() - INTERVAL 1 DAY, `streak` + 1, 1),
                     `spins` = `spins` + 1,
                     `last_spin_on` = CURDATE()
                 WHERE `user_id` = :id AND `last_spin_on` < CURDATE()',
                ['id' => $userId],
            );

            if ($modifie === 0) {
                return null;
            }
        }

        $ligne = $this->connection->selectOne(
            'SELECT `streak`, `spins` FROM `mobile_wheel` WHERE `user_id` = :id',
            ['id' => $userId],
        );

        return ['streak' => (int) ($ligne['streak'] ?? 1), 'spins' => (int) ($ligne['spins'] ?? 1)];
    }
}
