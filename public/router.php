<?php

declare(strict_types=1);

/**
 * Routeur de développement pour le serveur intégré PHP.
 *
 * `php -S 127.0.0.1:8000 -t public public/router.php`
 *
 * Sans routeur explicite, le serveur intégré répond 404 (sans invoquer
 * index.php) pour toute URI à extension statique absente du document root —
 * ce qui casserait la diffusion de `/uploads/forum/*.webp`. Ce routeur sert
 * les fichiers réels et transmet tout le reste à l'application.
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';

// Servir les fichiers uploadés depuis storage/uploads
$uploadPrefix = '/uploads/';
if (str_starts_with($path, $uploadPrefix)) {
    $storagePath = __DIR__ . '/../storage/uploads' . substr($path, strlen($uploadPrefix));
    if (is_file($storagePath)) {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimeTypes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'js' => 'application/javascript',
            'css' => 'text/css',
            'mjs' => 'application/javascript',
        ];
        $mime = $mimeTypes[$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Cache-Control: no-cache, no-store, must-revalidate');
        readfile($storagePath);
        return true;
    }
}

if ($path !== '/' && is_file(__DIR__ . $path)) {
    // En développement, les assets JS/CSS ne doivent pas être mis en cache :
    // le navigateur sinon sert un module obsolète et ignore les corrections.
    // Le serveur intégré PHP ne lit pas les header() quand on return false,
    // donc on sert le fichier manuellement avec les en-têtes anti-cache.
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (in_array($ext, ['js', 'css', 'mjs'], true)) {
        $mime = ['js' => 'application/javascript', 'mjs' => 'application/javascript', 'css' => 'text/css'][$ext];
        header('Content-Type: ' . $mime);
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        readfile(__DIR__ . $path);
        return true;
    }

    return false;
}

require __DIR__ . '/index.php';
