<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Http\Middleware;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PermissionService;
use Closure;

/**
 * Exige un droit d'agir sur un torrent existant : le publier (torrent.upload),
 * le modifier (torrent.edit_own / torrent.edit_any) ou le retirer
 * (torrent.delete).
 *
 * Ces trois routes (`/torrents/{id}/modifier` en GET et POST, et
 * `/torrents/{id}/supprimer`) étaient protégées par `RequireTorrentUpload`
 * seul, qui n'exige que `torrent.upload`. Un modérateur torrents avec
 * `torrent.edit_any`/`torrent.delete` mais sans `torrent.upload` voyait donc
 * les boutons « Modifier »/« Retirer » (affichés selon ces permissions-là
 * dans les vues) tomber en 403 au clic, alors que le contrôleur derrière
 * (`UploadController` via `TorrentPublishService::editable()` et `TorrentRemovalService::remove()`)
 * revérifie correctement la bonne permission pour chaque action.
 *
 * Le contrôleur reste la seule autorité sur QUELLE action est permise
 * (modifier son propre torrent, modifier n'importe lequel, ou le
 * supprimer) : ce middleware ne fait que laisser passer quiconque a AU
 * MOINS un des droits pertinents, pour ne pas bloquer avant même d'avoir pu
 * évaluer le cas précis.
 */
final class RequireTorrentEditOrUpload implements Middleware
{
    private const PERMISSIONS = ['torrent.upload', 'torrent.edit_own', 'torrent.edit_any', 'torrent.delete'];

    public function __construct(
        private readonly AuthService $auth,
        private readonly PermissionService $permissions,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $userId = $this->auth->id();

        foreach (self::PERMISSIONS as $permission) {
            if ($this->permissions->has($userId, $permission)) {
                return $next($request);
            }
        }

        throw new ForbiddenException();
    }
}
