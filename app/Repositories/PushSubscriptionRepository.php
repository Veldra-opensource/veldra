<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Abonnements Web Push par membre.
 *
 * Un membre peut avoir plusieurs abonnements (un par navigateur/appareil). Le
 * contenu des clés n'est jamais loggé : ce sont des secrets de chiffrement
 * propres à chaque navigateur, pas des données comportementales.
 */
final class PushSubscriptionRepository extends Repository
{
    protected string $table = 'push_subscriptions';

    /**
     * Enregistre un abonnement, ou le met à jour s'il existe déjà pour le
     * même utilisateur et le même endpoint.
     */
    public function subscribe(int $userId, string $endpoint, string $p256dhKey, string $authKey): void
    {
        $existing = $this->connection->select(
            'SELECT `id` FROM `push_subscriptions`
             WHERE `user_id` = :uid AND `endpoint` = :endpoint LIMIT 1',
            ['uid' => $userId, 'endpoint' => $endpoint],
        );

        if ($existing !== []) {
            $this->connection->execute(
                'UPDATE `push_subscriptions`
                 SET `p256dh_key` = :p, `auth_key` = :a
                 WHERE `id` = :id',
                ['p' => $p256dhKey, 'a' => $authKey, 'id' => (int) $existing[0]['id']],
            );

            return;
        }

        $this->insert([
            'user_id' => $userId,
            'endpoint' => $endpoint,
            'p256dh_key' => $p256dhKey,
            'auth_key' => $authKey,
        ]);
    }

    /**
     * Supprime un abonnement par son endpoint.
     */
    public function unsubscribe(int $userId, string $endpoint): void
    {
        $this->connection->execute(
            'DELETE FROM `push_subscriptions`
             WHERE `user_id` = :uid AND `endpoint` = :endpoint',
            ['uid' => $userId, 'endpoint' => $endpoint],
        );
    }

    /**
     * Tous les abonnements d'un membre.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        return $this->connection->select(
            'SELECT `endpoint`, `p256dh_key`, `auth_key`
             FROM `push_subscriptions` WHERE `user_id` = :uid',
            ['uid' => $userId],
        );
    }

    /**
     * Supprime les abonnements dont l'endpoint ne répond plus (410 Gone).
     */
    public function purgeEndpoint(string $endpoint): void
    {
        $this->connection->execute(
            'DELETE FROM `push_subscriptions` WHERE `endpoint` = :endpoint',
            ['endpoint' => $endpoint],
        );
    }
}