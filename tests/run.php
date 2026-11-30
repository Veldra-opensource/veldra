<?php

declare(strict_types=1);

/**
 * Lanceur de la suite complète : charge les cas unitaires puis fonctionnels.
 *
 * Usage : php tests/run.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Support/TestRunner.php';
require __DIR__ . '/Support/InMemorySession.php';

$test = new TestRunner();

foreach (glob(__DIR__ . '/Unit/*.php') ?: [] as $file) {
    (require $file)($test);
}

// Les tests fonctionnels touchent la base : ils ne s'exécutent que si elle est
// joignable, pour que la suite unitaire reste utilisable sans serveur MySQL.
foreach (glob(__DIR__ . '/Feature/*.php') ?: [] as $file) {
    (require $file)($test);
}

exit($test->summary());
