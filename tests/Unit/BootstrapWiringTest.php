<?php

declare(strict_types=1);

use AtlasTorrent\Core\Application;
use AtlasTorrent\Core\Container;

/**
 * Câblage du conteneur : chaque contrôleur doit pouvoir être construit avec
 * les liaisons réelles de bootstrap/app.php.
 *
 * Une liaison qui oublie un argument du constructeur ne casse qu'à la première
 * visite de la page concernée, en 500 (cas de /parametres/profil quand
 * AccountDeletionService a reçu le TrackerClient). Ce test la repère avant.
 */
return static function (TestRunner $test): void {
    $test->suite('Câblage du conteneur');

    /** @var Application $application */
    $application = require dirname(__DIR__, 2) . '/bootstrap/app.php';
    $container = (new ReflectionProperty($application, 'container'))->getValue($application);
    assert($container instanceof Container);

    $root = dirname(__DIR__, 2) . '/app/Controllers/';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    $normalizedRoot = str_replace('\\', '/', $root);
    $checked = 0;

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen($normalizedRoot), -4);
        $class = 'AtlasTorrent\\Controllers\\' . str_replace('/', '\\', $relative);

        if (!class_exists($class) || (new ReflectionClass($class))->isAbstract()) {
            continue;
        }

        ++$checked;
        $error = null;

        try {
            $container->make($class);
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }

        $test->assert($class . ' se construit' . ($error === null ? '' : ' — ' . $error), $error === null);
    }

    $test->assert('des contrôleurs ont été vérifiés', $checked > 0);
};
