<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Database;

/**
 * Contrat d'une migration.
 *
 * Chaque migration est réversible : `down()` doit annuler exactement ce que
 * `up()` a créé, faute de quoi un retour arrière laisserait le schéma dans un
 * état incohérent.
 */
interface Migration
{
    public function up(Connection $connection): void;

    public function down(Connection $connection): void;

    /** Description courte affichée par le lanceur. */
    public function description(): string;
}
