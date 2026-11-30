<?php

declare(strict_types=1);

use AtlasTorrent\Core\Bencode\BencodeEncoder;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Http\HttpClientInterface;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\TorrentPublishRepository;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Torrent\PublicScrapeService;
use AtlasTorrent\Services\Torrent\SwarmRefreshService;
use AtlasTorrent\Services\TrackerClient;

/**
 * Faux client HTTP : route selon la destination. L'API interne du tracker
 * répond en JSON, un tracker public d'origine répond en bencode — une seule
 * réponse pour les deux rendrait le test impossible.
 */
final class SwarmFakeHttpClient implements HttpClientInterface
{
    public function __construct(
        private readonly string $statsBody,
        private readonly string $scrapeBody,
    ) {
    }

    public function get(string $url, array $headers = []): array
    {
        if (str_contains($url, '/api/internal/')) {
            return ['ok' => true, 'status' => 200, 'body' => $this->statsBody];
        }

        return ['ok' => true, 'status' => 200, 'body' => $this->scrapeBody];
    }

    /**
     * Les requêtes groupées repassent par `get()` : le double n'a pas à
     * simuler le parallélisme pour que le service se comporte pareil.
     */
    public function getMany(array $urls, array $headers = []): array
    {
        $reponses = [];

        foreach ($urls as $clef => $url) {
            $reponses[$clef] = $this->get($url, $headers);
        }

        return $reponses;
    }

    public function post(string $url, array $payload, array $headers = []): array
    {
        return ['ok' => false, 'status' => 0, 'body' => ''];
    }

    public function delete(string $url, array $headers = []): array
    {
        return ['ok' => false, 'status' => 0, 'body' => ''];
    }
}

/**
 * À la publication (ou à la validation), les compteurs d'essaim d'un torrent
 * doivent être relevés immédiatement : seedeurs/leechers/completed du tracker
 * interne pour tous, seedeurs des trackers d'origine par un scrape pour les
 * torrents publics. La suite nettoie ses torrents, elle peut être relancée.
 */
return static function (TestRunner $test): void {
    $basePath = dirname(__DIR__, 2);

    Env::load($basePath . '/.env');
    $config = new Config($basePath . '/config');
    $config->load();

    $logger = new Logger($basePath . '/storage/logs', 'critical');
    $connection = new Connection((array) $config->get('database.connections.migration', []), $logger);

    try {
        $connection->scalar('SELECT 1');
    } catch (DatabaseException) {
        $test->suite('Rafraîchissement de l\'essaim (ignoré — base injoignable)');

        return;
    }

    $test->suite('Rafraîchissement de l\'essaim à la publication');

    $config->set('tracker.api.url', 'https://tracker.veldra.cc');
    $config->set('tracker.api.key', 'une-cle-de-test-assez-longue');

    $categorieId = (int) $connection->scalar(
        'SELECT `id` FROM `torrent_categories` WHERE `slug` = \'autres\''
    );

    $roleId = (int) $connection->scalar(
        'SELECT `id` FROM `roles` WHERE `name` = :n',
        ['n' => 'member'],
    );

    $username = 'swarm_' . bin2hex(random_bytes(4));
    $connection->execute(
        'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`)
         VALUES (:u, :c, :p, :s, :k, :r)',
        [
            'u' => $username,
            'c' => UserRepository::canonicalize($username),
            'p' => password_hash('x', PASSWORD_DEFAULT),
            's' => password_hash('x', PASSWORD_DEFAULT),
            'k' => bin2hex(random_bytes(32)),
            'r' => $roleId,
        ],
    );
    $userId = (int) $connection->scalar(
        'SELECT `id` FROM `users` WHERE `username_canonical` = :c',
        ['c' => UserRepository::canonicalize($username)],
    );

    $publications = new TorrentPublishRepository($connection);
    $torrents = new TorrentRepository($connection);

    $graine = bin2hex(random_bytes(4));
    $hashPrive = bin2hex(random_bytes(20));
    $hashPublic = bin2hex(random_bytes(20));

    $creer = static fn (string $hash, string $titre, array $announceUrls): int => $publications->create([
        'category_id' => $categorieId,
        'uploader_id' => $userId,
        'team_id' => null,
        'title' => 'Release swarm ' . $graine . ' ' . $titre,
        'info_hash' => $hash,
        'description' => 'Une description suffisamment longue pour passer la validation.',
        'description_rendered' => '<p>Une description suffisamment longue pour passer la validation.</p>',
        'nfo' => null,
        'nfo_source' => null,
        'size_bytes' => 1024,
        'file_count' => 1,
        'is_freeleech' => false,
        'freeleech_until' => null,
        'is_exclusive' => false,
        'is_public' => $announceUrls !== [],
        'announce_urls' => $announceUrls,
        'status' => 'active',
        'files' => [['path' => 'release ' . $graine, 'size' => 1024]],
    ]);

    // --- Torrent privé : seuls les compteurs du tracker interne sont relevés.
    $priveId = $creer($hashPrive, 'privée', []);

    // Réponse du tracker interne : 3 seedeurs, 2 leechers, 5 completions.
    $statsPrive = json_encode(['torrents' => [$priveId => ['seeders' => 3, 'leechers' => 2, 'completed' => 5]]]);
    $fakePrive = new SwarmFakeHttpClient($statsPrive, '');
    $servicePrive = new SwarmRefreshService(
        $publications,
        $torrents,
        new TrackerClient($config, $fakePrive, $logger),
        new PublicScrapeService($fakePrive),
    );

    $servicePrive->refreshForTorrent($priveId);

    $test->same('privé : seedeurs du tracker relevés', 3, (int) $connection->scalar(
        'SELECT `seeders` FROM `torrents` WHERE `id` = :id', ['id' => $priveId],
    ));
    $test->same('privé : leechers du tracker relevés', 2, (int) $connection->scalar(
        'SELECT `leechers` FROM `torrents` WHERE `id` = :id', ['id' => $priveId],
    ));
    $test->same('privé : complétions du tracker relevées', 5, (int) $connection->scalar(
        'SELECT `times_completed` FROM `torrents` WHERE `id` = :id', ['id' => $priveId],
    ));
    $test->same('privé : aucun compteur public posé', 0, (int) $connection->scalar(
        'SELECT `public_seeders` FROM `torrents` WHERE `id` = :id', ['id' => $priveId],
    ));

    // --- Torrent public : en plus des compteurs du tracker, un scrape immédiat
    // des trackers d'origine — 4 seedeurs, 1 leecher, 9 complétions.
    $publicId = $creer($hashPublic, 'publique', ['https://tracker.public.example/announce']);
    $scrapeBody = BencodeEncoder::encode([
        'files' => [
            hex2bin($hashPublic) => [
                'complete' => 4,
                'incomplete' => 1,
                'downloaded' => 9,
            ],
        ],
    ]);
    $statsPublic = json_encode(['torrents' => [$publicId => ['seeders' => 1, 'leechers' => 0, 'completed' => 1]]]);
    $fakePublic = new SwarmFakeHttpClient($statsPublic, $scrapeBody);
    $servicePublic = new SwarmRefreshService(
        $publications,
        $torrents,
        new TrackerClient($config, $fakePublic, $logger),
        new PublicScrapeService($fakePublic),
    );

    $servicePublic->refreshForTorrent($publicId);

    $test->same('public : seedeurs du tracker relevés', 1, (int) $connection->scalar(
        'SELECT `seeders` FROM `torrents` WHERE `id` = :id', ['id' => $publicId],
    ));
    $test->same('public : seedeurs d\'origine relevés au scrape', 4, (int) $connection->scalar(
        'SELECT `public_seeders` FROM `torrents` WHERE `id` = :id', ['id' => $publicId],
    ));
    $test->same('public : leechers d\'origine relevés au scrape', 1, (int) $connection->scalar(
        'SELECT `public_leechers` FROM `torrents` WHERE `id` = :id', ['id' => $publicId],
    ));
    $test->same('public : complétions d\'origine relevées au scrape', 9, (int) $connection->scalar(
        'SELECT `public_completed` FROM `torrents` WHERE `id` = :id', ['id' => $publicId],
    ));

    // --- Nettoyage : les torrents et le compte créés pour le test.
    $connection->execute('DELETE FROM `torrent_files` WHERE `torrent_id` = :id', ['id' => $priveId]);
    $connection->execute('DELETE FROM `torrent_files` WHERE `torrent_id` = :id', ['id' => $publicId]);
    $connection->execute('DELETE FROM `torrents` WHERE `id` IN (:a, :b)', ['a' => $priveId, 'b' => $publicId]);
    $connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $userId]);
};
