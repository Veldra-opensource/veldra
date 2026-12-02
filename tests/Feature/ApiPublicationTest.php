<?php

declare(strict_types=1);

use AtlasTorrent\Controllers\Api\TorrentSubmissionController;
use AtlasTorrent\Controllers\Api\V1Controller;
use AtlasTorrent\Core\Application;
use AtlasTorrent\Core\Cache\ArrayCache;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Container;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Middleware\AuthenticateApiToken;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\ApiTokenService;

/**
 * API de publication : ce qu'un outil d'envoi doit pouvoir lire, et ce qui
 * l'arrête.
 *
 * - `/api/v1/categories` donne l'identifiant de chaque catégorie et ses
 *   groupes d'attributs, obligatoires ou non, avec les identifiants d'options ;
 * - seul un jeton créé avec la portée `upload` publie ;
 * - les envois sont plafonnés par minute et par compte.
 *
 * Les contrôleurs sont construits par le conteneur réel : un défaut de câblage
 * casserait ici, pas en production.
 */
return static function (TestRunner $test): void {
    /** @var Application $application */
    $application = require dirname(__DIR__, 2) . '/bootstrap/app.php';
    $container = (new ReflectionProperty($application, 'container'))->getValue($application);
    assert($container instanceof Container);

    $connection = $container->make(Connection::class);

    try {
        $connection->scalar('SELECT 1');
    } catch (DatabaseException) {
        $test->suite('API de publication (ignoré — base injoignable)');

        return;
    }

    $test->suite('API de publication');

    $config = $container->make(Config::class);
    $tokens = $container->make(ApiTokenService::class);

    // Compteurs en mémoire : la suite ne doit ni lire ni laisser de traces
    // dans le cache de l'instance.
    $container->instance(RateLimiter::class, new RateLimiter(new ArrayCache()));

    $creerCompte = static function (string $role) use ($connection): int {
        $username = 'apipub_' . bin2hex(random_bytes(4));
        $connection->execute(
            'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`)
             VALUES (:u, :c, :p, :s, :k, (SELECT `id` FROM `roles` WHERE `name` = :r))',
            [
                'u' => $username,
                'c' => UserRepository::canonicalize($username),
                'p' => password_hash('x', PASSWORD_DEFAULT),
                's' => password_hash('x', PASSWORD_DEFAULT),
                'k' => bin2hex(random_bytes(32)),
                'r' => $role,
            ],
        );

        return (int) $connection->scalar(
            'SELECT `id` FROM `users` WHERE `username_canonical` = :c',
            ['c' => UserRepository::canonicalize($username)],
        );
    };

    $membre = $creerCompte('member');
    $nouveau = $creerCompte('newcomer');

    try {
        // --- Portées à la création ------------------------------------------
        $lecture = $tokens->create($membre, 'Lecture seule');
        $envoi = $tokens->create($membre, 'Outil d’envoi', ['upload', 'admin', 'upload']);

        $test->same('jeton sans case cochée : aucune portée', [], $lecture['scopes']);
        $test->same('portée inconnue ignorée, doublon fusionné', ['upload'], $envoi['scopes']);
        $test->same('la portée est relue à l’authentification', ['upload'], $tokens->resolve($envoi['token'])['scopes'] ?? null);
        $test->same('jeton de lecture : aucune portée relue', [], $tokens->resolve($lecture['token'])['scopes'] ?? null);

        $parNom = [];
        foreach ($tokens->activeFor($membre) as $actif) {
            $parNom[$actif['name']] = $actif['scopes'];
        }
        $test->same('la liste des jetons affiche la portée', ['upload'], $parNom['Outil d’envoi'] ?? null);

        // Un jeton antérieur à la migration a une colonne vide : il perd le droit de publier.
        $connection->execute(
            'UPDATE `api_tokens` SET `scopes` = \'\' WHERE `user_id` = :id AND `name` = :n',
            ['id' => $membre, 'n' => 'Lecture seule'],
        );
        $test->same('ancien jeton : aucune portée', [], $tokens->resolve($lecture['token'])['scopes'] ?? null);

        // --- Le middleware transmet la portée -------------------------------
        $authentifier = static function (string $jeton) use ($tokens): ApiContext {
            $contexte = new ApiContext();
            (new AuthenticateApiToken($tokens, new RateLimiter(new ArrayCache()), $contexte))->handle(
                Request::create('GET', '/api/v1/moi', [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $jeton]),
                static fn (Request $r): Response => new Response('ok', 200),
            );

            return $contexte;
        };

        $test->assert('jeton d’envoi : portée upload dans le contexte', $authentifier($envoi['token'])->hasScope('upload'));
        $test->assert('jeton de lecture : pas de portée upload', !$authentifier($lecture['token'])->hasScope('upload'));
        $test->assert('contexte vide : aucune portée', !(new ApiContext())->hasScope('upload'));

        // --- Catégories ------------------------------------------------------
        $categoriesPour = static function (int $userId) use ($container): array {
            $container->make(ApiContext::class)->bind($userId);
            $reponse = $container->make(V1Controller::class)->categories();

            return json_decode($reponse->content(), true)['items'] ?? [];
        };

        $items = $categoriesPour($membre);
        $test->assert('des catégories sont listées', $items !== []);
        $test->assert('chaque catégorie porte un id entier', array_filter(
            $items,
            static fn (array $c): bool => !is_int($c['id'] ?? null),
        ) === []);

        $attendus = array_map('intval', array_column($connection->select(
            'SELECT `id` FROM `torrent_categories` WHERE `is_active` = 1 ORDER BY `id`',
        ), 'id'));
        $listes = array_column($items, 'id');
        sort($listes);
        $test->same('les ids sont ceux de la base', $attendus, $listes);

        $avecObligatoire = (int) $connection->scalar(
            'SELECT g.`category_id` FROM `torrent_attribute_groups` g
             JOIN `torrent_categories` c ON c.`id` = g.`category_id`
             WHERE g.`is_required` = 1 AND c.`is_active` = 1 AND (c.`upload_permission` IS NULL OR c.`upload_permission` = \'\')
             ORDER BY g.`category_id` LIMIT 1',
        );

        if ($avecObligatoire > 0) {
            $categorie = array_values(array_filter($items, static fn (array $c): bool => $c['id'] === $avecObligatoire))[0];
            $obligatoires = array_values(array_filter($categorie['attributes'], static fn (array $g): bool => $g['required']));
            $groupeId = (int) $connection->scalar(
                'SELECT `id` FROM `torrent_attribute_groups`
                 WHERE `category_id` = :c AND `is_required` = 1 ORDER BY `position`, `id` LIMIT 1',
                ['c' => $avecObligatoire],
            );
            $test->assert('les groupes obligatoires sont marqués', $obligatoires !== []);
            $test->same('le groupe porte son id', $groupeId, $obligatoires[0]['id']);
            $test->same(
                'le champ multipart est indiqué',
                'attributes[' . $obligatoires[0]['slug'] . '][]',
                $obligatoires[0]['field'],
            );
            $optionId = (int) $connection->scalar(
                'SELECT `id` FROM `torrent_attribute_values` WHERE `group_id` = :g ORDER BY `position`, `id` LIMIT 1',
                ['g' => $groupeId],
            );
            $test->same('les options portent leur id', $optionId, $obligatoires[0]['options'][0]['id'] ?? null);
            $test->assert('un membre peut publier dans une catégorie ouverte', $categorie['can_upload']);
        }

        $reservee = (int) $connection->scalar(
            'SELECT `id` FROM `torrent_categories` WHERE `is_active` = 1 AND `upload_permission` = \'admin.access\' LIMIT 1',
        );

        if ($reservee > 0) {
            $categorie = array_values(array_filter($items, static fn (array $c): bool => $c['id'] === $reservee))[0];
            $test->assert('une catégorie réservée est marquée non publiable', !$categorie['can_upload']);
        }

        $test->assert(
            'un compte sans droit de publier ne peut publier nulle part',
            array_filter($categoriesPour($nouveau), static fn (array $c): bool => $c['can_upload']) === [],
        );

        // --- Publication ------------------------------------------------------
        $publier = static function (int $userId, array $scopes) use ($container): Response {
            $container->make(ApiContext::class)->bind($userId, $scopes);

            return $container->make(TorrentSubmissionController::class)
                ->store(Request::create('POST', '/api/v1/torrents'));
        };
        $corps = static fn (Response $r): array => json_decode($r->content(), true) ?? [];

        $config->set('app.api_torrent_submission', false);
        $test->same('fonction désactivée : 404', 404, $publier($membre, ['upload'])->status());

        $config->set('app.api_torrent_submission', true);
        $config->set('app.api_upload_per_minute', 2);

        $refus = $publier($membre, []);
        $test->same('jeton sans portée upload : 403', 403, $refus->status());
        $test->same('jeton sans portée upload : code explicite', 'portee_insuffisante', $corps($refus)['error'] ?? null);

        $vide = $publier($membre, ['upload']);
        $test->same('jeton avec portée : la demande est examinée (422 sans fichier)', 422, $vide->status());
        $test->same('les champs manquants sont détaillés', 'champs_invalides', $corps($vide)['error'] ?? null);

        $publier($membre, ['upload']);
        $trop = $publier($membre, ['upload']);
        $test->same('au-delà de la limite par minute : 429', 429, $trop->status());
        $test->same('la limite a un code explicite', 'trop_de_publications', $corps($trop)['error'] ?? null);
        $test->same('Retry-After indique l’attente', '60', $trop->headers()['retry-after'] ?? null);

        $test->same(
            'la limite est propre à chaque compte',
            403,
            $publier($nouveau, ['upload'])->status(),
        );
    } finally {
        $config->set('app.api_torrent_submission', false);
        $connection->execute('DELETE FROM `api_tokens` WHERE `user_id` IN (:a, :b)', ['a' => $membre, 'b' => $nouveau]);
        $connection->execute('DELETE FROM `users` WHERE `id` IN (:a, :b)', ['a' => $membre, 'b' => $nouveau]);
    }
};
