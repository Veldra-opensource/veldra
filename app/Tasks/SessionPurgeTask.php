<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Core\Session\SessionFiles;

/**
 * Supprime les sessions expirées du stockage.
 *
 * Le répertoire des sessions grossit sans nettoyage : chaque visite y écrit un
 * fichier, et le ramasse-miettes de PHP est probabiliste — souvent désactivé
 * sur les distributions, qui comptent sur une tâche planifiée pour le faire.
 * Ici, c'est celle-ci.
 */
final class SessionPurgeTask implements Task
{
    public function __construct(
        private readonly SessionFiles $sessions,
        private readonly Config $config,
    ) {
    }

    public function name(): string
    {
        return 'session-purge';
    }

    public function interval(): int
    {
        return 360;
    }

    public function run(): string
    {
        // Les sessions sont des fichiers : cette tâche vidait une table
        // `sessions` qu'aucune ligne de code n'alimente, et annonçait donc
        // « 0 session purgée » à chaque passage depuis toujours.
        $purgees = $this->sessions->purgeExpired(
            (int) $this->config->get('session.lifetime', 7200),
        );

        return sprintf('%d session(s) purgée(s)', $purgees);
    }
}
