<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Journalisation : niveau retenu et durée de conservation. Les journaux sont
 * techniques uniquement — ni pseudo, ni contenu utilisateur (Zero Log).
 */
return [
    // Journalisation technique uniquement — jamais de donnée utilisateur
    // (politique Zero Log, SECURITY.md). « none » désactive tout journal.
    'level' => Env::get('LOG_LEVEL', 'error'),
    'retention_days' => (int) Env::get('LOG_RETENTION_DAYS', 14),
];
