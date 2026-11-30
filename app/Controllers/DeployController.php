<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;

/**
 * Vidage des caches après déploiement.
 *
 * Appelé par le workflow GitHub Actions après le dépôt FTP. Protégé par un
 * jeton (`deploy.token`) transmis en `Authorization: Bearer`. Ne fait que
 * vider l'OPcache et le cache fichier, jamais de lecture ni d'écriture de
 * données.
 */
final class DeployController
{
    public function __construct(private readonly Config $config)
    {
    }

    public function clear(Request $request): Response
    {
        $token = (string) $this->config->get('deploy.token', '');
        $header = (string) $request->header('Authorization');
        $provided = str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';

        if ($token === '' || !hash_equals($token, $provided)) {
            return new JsonResponse(['ok' => false, 'message' => 'Forbidden'], 403);
        }

        if (function_exists('opcache_reset')) {
            opcache_reset();
        }

        $cacheDir = dirname(__DIR__, 2) . '/storage/cache';

        foreach (glob($cacheDir . '/*.cache') ?: [] as $file) {
            @unlink($file);
        }

        return new JsonResponse(['ok' => true]);
    }
}
