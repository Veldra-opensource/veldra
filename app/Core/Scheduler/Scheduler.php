<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Scheduler;

use AtlasTorrent\Core\Cache\CacheInterface;

/**
 * Ordonnanceur de tâches d'arrière-plan.
 *
 * Un seul cron système appelle `bin/cron` chaque minute ; le scheduler
 * décide quelles tâches exécuter selon leur intervalle. Le timestamp de
 * dernière exécution est persisté dans le cache : un redémarrage du
 * serveur ne fait pas repartir tout à zéro.
 *
 * Le verrou par tâche empêche un chevauchement : si une tâche tourne encore
 * quand son intervalle s'écoule de nouveau, elle est sautée plutôt
 * qu'exécutée deux fois.
 */
final class Scheduler
{
    /** @var array<int, Task> */
    private array $tasks = [];

    public function __construct(
        private readonly CacheInterface $cache,
    ) {
    }

    public function add(Task $task): void
    {
        $this->tasks[] = $task;
    }

    /**
     * Exécute les tâches dont l'intervalle est écoulé.
     *
     * @return array<int, array{name: string, status: string, message: string}>
     */
    public function dispatch(): array
    {
        $results = [];

        foreach ($this->tasks as $task) {
            $name = $task->name();

            if (!$this->isDue($name, $task->interval())) {
                continue;
            }

            if ($this->isLocked($name)) {
                $results[] = ['name' => $name, 'status' => 'skipped', 'message' => 'Déjà en cours.'];
                continue;
            }

            $this->lock($name);

            try {
                $message = $task->run();
                $this->markRan($name);
                $results[] = ['name' => $name, 'status' => 'ok', 'message' => $message];
            } catch (\Throwable $e) {
                $results[] = ['name' => $name, 'status' => 'error', 'message' => $e->getMessage()];
            } finally {
                $this->unlock($name);
            }
        }

        return $results;
    }

    private function isDue(string $name, int $intervalMinutes): bool
    {
        $key = "cron:last:{$name}";
        $last = $this->cache->get($key);

        if ($last === null) {
            return true;
        }

        return (time() - (int) $last) >= ($intervalMinutes * 60);
    }

    private function markRan(string $name): void
    {
        $this->cache->put("cron:last:{$name}", (string) time(), 86400);
    }

    private function isLocked(string $name): bool
    {
        return $this->cache->get("cron:lock:{$name}") !== null;
    }

    private function lock(string $name): void
    {
        $this->cache->put("cron:lock:{$name}", '1', 3600);
    }

    private function unlock(string $name): void
    {
        $this->cache->forget("cron:lock:{$name}");
    }
}
