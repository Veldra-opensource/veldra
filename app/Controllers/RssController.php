<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Services\DownloadGuard;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\RssFeedService;
use AtlasTorrent\Services\Torrent\TorrentActionService;

/**
 * Flux RSS personnel, authentifié par la clé du membre.
 *
 * Aucune session : un agrégateur ne sait pas se connecter, il présente une URL
 * et lit la réponse. La clé RSS remplace donc le cookie — mais elle ne donne
 * accès qu'à la lecture du catalogue et au téléchargement des `.torrent` du
 * membre, jamais à son compte.
 *
 * La clé d'annonce n'apparaît nulle part dans le flux : c'est ici que le
 * `.torrent` est reconstruit avec elle, au moment de le servir.
 */
final class RssController
{
    public function __construct(
        private readonly RssFeedService $feed,
        private readonly UserRepository $users,
        private readonly TorrentActionService $actions,
        private readonly DownloadGuard $downloadGuard,
    ) {
    }

    /**
     * Le flux lui-même.
     */
    public function feed(Request $request): Response
    {
        $key = (string) $request->route('key');
        $userId = $this->feed->userIdForKey($key)
            ?? throw new NotFoundException('Flux introuvable.');

        $xml = $this->feed->build($userId, $key, [
            'categorie' => (string) $request->string('categorie'),
            'q' => (string) $request->string('q'),
            'exclusif' => $request->string('exclusif') === '1',
        ]);

        return new Response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=utf-8',
            // Un flux personnel ne doit être gardé par aucun intermédiaire :
            // il porte une clé et le catalogue d'un compte précis.
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Le `.torrent` d'une entrée du flux.
     *
     * Servi avec la clé d'annonce du porteur de la clé RSS, jamais avec celle
     * inscrite dans l'URL : le flux peut être lu par un agrégateur sans que la
     * clé qui vaut ratio n'y figure jamais.
     */
    public function download(Request $request): Response
    {
        $userId = $this->feed->userIdForKey((string) $request->route('key'))
            ?? throw new NotFoundException('Flux introuvable.');

        $user = $this->users->findById($userId) ?? throw new NotFoundException('Compte introuvable.');

        $this->downloadGuard->assertAllowed($user);

        $metainfo = $this->actions->metainfo((int) $request->route('id'), $userId);

        return new Response($metainfo['content'], 200, [
            'Content-Type' => 'application/x-bittorrent',
            'Content-Disposition' => 'attachment; filename="'
                . str_replace(['"', "\r", "\n"], '', $metainfo['filename']) . '"',
        ]);
    }
}
