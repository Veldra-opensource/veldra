<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api;

use AtlasTorrent\Controllers\Torrent\UploadController;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\DuplicateTorrentException;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\UploadException;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Torrent\SwarmRefreshService;
use AtlasTorrent\Services\Torrent\TorrentActionService;
use AtlasTorrent\Services\Torrent\TorrentScreenshotService;
use Throwable;

/** Reçoit une publication multipart au nom du porteur d’un jeton personnel. */
final class TorrentSubmissionController
{
    public function __construct(
        private readonly Config $config,
        private readonly ApiContext $context,
        private readonly PermissionService $permissions,
        private readonly UploadController $upload,
        private readonly TorrentScreenshotService $screenshots,
        private readonly TorrentActionService $actions,
        private readonly SwarmRefreshService $swarm,
    ) {
    }

    public function store(Request $request): JsonResponse
    {
        if ($this->config->get('app.api_torrent_submission', false) !== true) {
            return new JsonResponse(['error' => 'envoi_api_desactive'], 404);
        }

        $userId = $this->context->requireUserId();
        if (!$this->permissions->has($userId, 'torrent.upload')) {
            return new JsonResponse(['error' => 'publication_interdite'], 403);
        }

        try {
            $result = $this->upload->submit($request, $userId);
        } catch (ValidationException $error) {
            return new JsonResponse(['error' => 'champs_invalides', 'fields' => $error->errors()], 422);
        } catch (DuplicateTorrentException) {
            return new JsonResponse(['error' => 'torrent_en_double'], 409);
        } catch (ForbiddenException $error) {
            return new JsonResponse(['error' => 'publication_interdite', 'message' => $error->getMessage()], 403);
        } catch (UploadException $error) {
            return new JsonResponse(['error' => 'envoi_invalide', 'message' => $error->getMessage()], 422);
        }

        $id = $result['id'];
        $warnings = [];
        try {
            $this->screenshots->append($id, $request->files('screenshots'));
        } catch (Throwable) {
            $warnings[] = 'captures_a_verifier';
        }
        try {
            if ($result['pending']) {
                $this->actions->registerPendingWithTracker($id);
            } else {
                $this->actions->registerWithTracker($id);
            }
            $this->swarm->refreshForTorrent($id);
        } catch (Throwable) {
            $warnings[] = 'synchronisation_tracker_a_verifier';
        }

        return new JsonResponse(['id' => $id, 'status' => $result['pending'] ? 'pending' : 'active',
            'warnings' => $warnings], 201);
    }
}
