<?php

declare(strict_types=1);

/**
 * Lance un ou plusieurs fichiers de test isolément.
 *
 * Usage : php tests/run_one.php tests/Feature/GameTest.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Support/TestRunner.php';
require __DIR__ . '/Support/InMemorySession.php';

$test = new TestRunner();

foreach (array_slice($argv, 1) as $file) {
    (require $file)($test);
}

exit($test->summary());
