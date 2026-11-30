<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Score de confiance d'un membre (ANTI_ABUSE.md).
 *
 * Une ligne par membre, tenue à jour par TrustScoreService à la lecture du
 * dossier. Le score n'est jamais exposé publiquement : ce dépôt n'est lu que
 * par l'administration.
 */
final class TrustRepository extends Repository
{
    protected string $table = 'user_trust';

    /**
     * Dernier score connu d'un membre.
     *
     * @return array<string, mixed>|null
     */
    public function forUser(int $userId): ?array
    {
        return $this->find($userId);
    }

    /**
     * Consigne un score calculé. Le calcul se fait toujours dans le service :
     * ici on ne fait que persister le résultat.
     *
     * @param array<string, mixed> $score
     */
    public function save(int $userId, array $score): void
    {
        $this->connection->execute(
            'INSERT INTO `user_trust`
                (`user_id`, `trust_score`, `risk_level`, `positive_score`, `negative_score`)
             VALUES (:user_id, :trust_score, :risk_level, :positive_score, :negative_score)
             ON DUPLICATE KEY UPDATE
                `trust_score` = VALUES(`trust_score`),
                `risk_level` = VALUES(`risk_level`),
                `positive_score` = VALUES(`positive_score`),
                `negative_score` = VALUES(`negative_score`)',
            [
                'user_id' => $userId,
                'trust_score' => $score['score'],
                'risk_level' => $score['risk_level'],
                'positive_score' => $score['positive'],
                'negative_score' => $score['negative'],
            ],
        );
    }
}
