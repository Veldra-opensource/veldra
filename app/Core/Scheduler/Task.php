<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Scheduler;

/**
 * Tâche planifiée en arrière-plan.
 *
 * Le scheduler appelle `run()` quand son intervalle est écoulé. Chaque tâche
 * est autonome : elle résout ses dépendances via le conteneur et ne lève
 * jamais d'exception vers le scheduler — une tâche en panne ne doit pas
 * bloquer les autres.
 */
interface Task
{
    /**
     * Identifiant court, utilisé pour le verrou et le journal.
     */
    public function name(): string;

    /**
     * Intervalle entre deux exécutions, en minutes.
     */
    public function interval(): int;

    /**
     * Exécute la tâche.
     *
     * @return string Message de réussite affiché dans le journal cron.
     */
    public function run(): string;
}
