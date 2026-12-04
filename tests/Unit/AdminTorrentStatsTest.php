<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Http\HttpClientInterface;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Services\Staff\AdminTorrentStats;
use AtlasTorrent\Services\TrackerClient;

return static function (TestRunner $test): void {
    $test->suite('Compteurs administration');
    $http = new class implements HttpClientInterface {
        public array $calls = [];
        public function get(string $url, array $headers = []): array
        {
            $this->calls[] = $url;
            return ['ok' => true, 'status' => 200, 'body' => '{"torrents":{"2":{"seeders":14,"leechers":1},"3":{"seeders":0,"leechers":0}}}'];
        }
        public function getMany(array $urls, array $headers = []): array
        {
            return array_map(fn ($url) => $this->get($url, $headers), $urls);
        }
        public function post(string $url, array $payload, array $headers = []): array
        {
            return [];
        }
        public function delete(string $url, array $headers = []): array
        {
            return [];
        }
    };
    $config = new Config(dirname(__DIR__, 2) . '/config');
    $config->load();
    $config->set('tracker.api.url', 'https://tracker.example.test');
    $config->set('tracker.api.key', 'test-key');
    $service = new AdminTorrentStats(new TrackerClient($config, $http, new Logger(dirname(__DIR__, 2) . '/storage/logs', 'critical')));
    $row = static fn (int $id, string $status): array => [
        'id' => $id, 'status' => $status, 'seeders' => 5, 'leechers' => 2,
        'public_seeders' => 3, 'public_leechers' => 1,
    ];
    $test->same('Liste vide', [], $service->hydrate([]));
    $test->same('Aucun appel pour liste vide', 0, count($http->calls));
    $rows = $service->hydrate([$row(2, 'active'), $row(3, 'pending'), $row(4, 'active'), $row(5, 'removed')]);
    $test->same('Un appel groupe', 1, count($http->calls));
    $test->same('Seed actif + public', 17, $rows[0]['seeders']);
    $test->same('Leech actif + public', 2, $rows[0]['leechers']);
    $test->same('Zero live remplace ancien compteur', 3, $rows[1]['seeders']);
    $test->same('Repli DB', 8, $rows[2]['seeders']);
    $test->same('Retire conserve sa valeur', 5, $rows[3]['seeders']);
};
