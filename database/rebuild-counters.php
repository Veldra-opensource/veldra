<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\ForumForumRepository;
use AtlasTorrent\Repositories\ForumTopicRepository;
use AtlasTorrent\Services\Forum\ForumCounters;

/**
 * Resynchronise les compteurs du forum depuis les données réelles.
 *
 * Les compteurs dénormalisés (messages par sujet, sujets et messages par
 * forum, dernier sujet actif) peuvent diverger après une intervention directe
 * en base : ce script les reconstruit entièrement pour qu'ils correspondent à
 * la réalité. Idempotent, à relancer sans risque.
 *
 * Usage : php database/rebuild-counters.php
 */

if (PHP_SAPI !== 'cli') {
    exit("Ce script s'exécute en ligne de commande uniquement.\n");
}

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

Env::load($basePath . '/.env');

$config = new Config($basePath . '/config');
$config->load();

$logger = new Logger($basePath . '/storage/logs', 'error');
$connection = new Connection((array) $config->get('database.connections.migration', []), $logger);

try {
    $counters = new ForumCounters(
        new ForumForumRepository($connection),
        new ForumTopicRepository($connection),
    );

    $refreshed = $counters->refreshAll();

    printf("\n\033[32m✓\033[0m %d forum(s) resynchronisé(s) depuis les données réelles.\n", $refreshed);
} catch (Throwable $exception) {
    fwrite(STDERR, "\n\033[31mÉchec :\033[0m " . $exception->getMessage() . "\n");
    exit(1);
}
