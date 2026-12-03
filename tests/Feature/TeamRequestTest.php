<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\ModerationLogRepository;
use AtlasTorrent\Repositories\NotificationRepository;
use AtlasTorrent\Repositories\PermissionRepository;
use AtlasTorrent\Repositories\TeamJoinRequestRepository;
use AtlasTorrent\Repositories\TeamRepository;
use AtlasTorrent\Repositories\TeamRequestRepository;
use AtlasTorrent\Repositories\UserPreferenceRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Community\TeamMembershipService;
use AtlasTorrent\Services\Community\TeamRequestService;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\PreferenceService;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * Teams demandées par les membres : dépôt, protection du nom, décision du
 * staff, puis adhésion gérée par le responsable.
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
        $test->suite('Demandes de team (ignoré — base injoignable)');

        return;
    }

    $test->suite('Demandes de team');

    $creerMembre = static function (string $prefixe) use ($connection): int {
        $name = $prefixe . bin2hex(random_bytes(3));
        $connection->execute(
            'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`)
             VALUES (:u, :c, :p, :s, :k, (SELECT `id` FROM `roles` ORDER BY `id` LIMIT 1))',
            [
                'u' => $name,
                'c' => UserRepository::canonicalize($name),
                'p' => password_hash('x', PASSWORD_DEFAULT),
                's' => password_hash('x', PASSWORD_DEFAULT),
                'k' => bin2hex(random_bytes(32)),
            ],
        );

        return $connection->lastInsertId();
    };

    $demandeur = $creerMembre('tr_dem_');
    $autre = $creerMembre('tr_aut_');
    $staff = $creerMembre('tr_stf_');

    $teams = new TeamRepository($connection);
    $notifier = new NotificationService(
        new NotificationRepository($connection),
        new PreferenceService(new UserPreferenceRepository($connection)),
    );
    $service = new TeamRequestService(
        $connection,
        new TeamRequestRepository($connection),
        $teams,
        new PermissionRepository($connection),
        $notifier,
        new ModerationLogService(new ModerationLogRepository($connection), $config),
    );
    $membership = new TeamMembershipService($teams, new TeamJoinRequestRepository($connection), $notifier);

    $nom = 'Team Test ' . bin2hex(random_bytes(3));
    $preuve = "Je suis le fondateur.\nhttps://exemple.org/releases/1 et https://autre.example/profil/moi.";
    $slugCree = null;

    try {
        $existante = $teams->allWithCounts()[0] ?? null;

        if ($existante !== null) {
            $test->throws(
                'on ne demande pas une team qui existe déjà sur le site',
                ValidationException::class,
                fn () => $service->submit($demandeur, (string) $existante['name'], null, null, $preuve),
            );
        }

        $id = $service->submit($demandeur, $nom, 'Présentation', '#58a6ff', $preuve);
        $test->assert('la demande est déposée', $id > 0);

        $test->throws(
            'une seule demande en attente par membre',
            ValidationException::class,
            fn () => $service->submit($demandeur, $nom . ' bis', null, null, $preuve),
        );
        $test->throws(
            'un nom en cours d\'examen est réservé',
            ValidationException::class,
            fn () => $service->submit($autre, mb_strtoupper($nom), null, null, $preuve),
        );

        $test->same(
            'les liens des preuves sont extraits pour le staff',
            ['https://exemple.org/releases/1', 'https://autre.example/profil/moi'],
            TeamRequestService::links($preuve),
        );
        $test->same('la file du staff montre la demande', 1, count(array_filter(
            $service->queue()['pending'],
            static fn (array $r): bool => (int) $r['id'] === $id,
        )));

        // Refus motivé : le motif revient au demandeur.
        $service->refuse($id, $staff, 'Liens sans rapport avec la team.');
        $etat = $service->forMember($demandeur);
        $test->assert('après un refus, plus rien en attente', $etat['pending'] === null);
        $test->same('le motif est visible du demandeur', 'Liens sans rapport avec la team.', $etat['history'][0]['refusal_reason'] ?? null);
        $test->throws(
            'une demande tranchée ne se retraite pas',
            ValidationException::class,
            fn () => $service->accept($id, $staff),
        );

        // Nouvelle demande, acceptée : la team naît avec son responsable.
        $id = $service->submit($demandeur, $nom, 'Présentation', '#58a6ff', $preuve);
        $slugCree = $service->accept($id, $staff);
        $team = $teams->findBySlug($slugCree);
        $test->assert('la team est créée', $team !== null);
        $teamId = (int) ($team['id'] ?? 0);
        $test->assert('le demandeur en est responsable', $teams->isLeader($teamId, $demandeur));
        $test->same('la couleur demandée est reprise', '#58a6ff', $team['color'] ?? null);
        $test->assert('le demandeur est notifié', (int) $connection->scalar(
            'SELECT COUNT(*) FROM `notifications` WHERE `user_id` = :id AND `type` = \'team.request_accepted\'',
            ['id' => $demandeur],
        ) === 1);

        // Adhésion : demandée, puis acceptée par le seul responsable.
        $membership->requestJoin($slugCree, $autre);
        $test->assert('demander n\'est pas entrer', !$teams->isMember($teamId, $autre));
        $test->same(
            'le responsable voit la demande',
            1,
            count($membership->viewerState($teamId, $demandeur, true)['joinRequests']),
        );
        $test->assert('le candidat voit sa demande en cours', $membership->viewerState($teamId, $autre, false)['hasRequested']);
        $test->throws(
            'seul le responsable accepte',
            ForbiddenException::class,
            fn () => $membership->accept($slugCree, $autre, $autre),
        );
        $membership->accept($slugCree, $demandeur, $autre);
        $test->assert('le candidat accepté est membre', $teams->isMember($teamId, $autre));

        $test->throws(
            'le responsable ne part pas en laissant la team sans tête',
            ForbiddenException::class,
            fn () => $membership->leave($slugCree, $demandeur),
        );
        $membership->promote($slugCree, $demandeur, $autre);
        $test->assert('le responsable peut passer la main', $teams->isLeader($teamId, $autre));
        $membership->remove($slugCree, $autre, $demandeur);
        $test->assert('le nouveau responsable peut retirer un membre', !$teams->isMember($teamId, $demandeur));

        // Rendu des vues.
        $view = new View($basePath . '/views');
        $view->share('csrfToken', str_repeat('a', 32));
        $view->share('currentUser', null);
        $view->share('can', fn (string $permission): bool => true);
        $view->share('errors', []);
        $view->share('old', []);
        $view->share('alerts', []);

        $html = $view->render('teams.request', [
            'title' => 'Demander une team',
            'active' => 'teams',
            ...$service->forMember($demandeur),
        ]);
        $test->assert('la page de demande rend le formulaire et l\'historique', str_contains($html, 'name="proof"') && str_contains($html, 'Refusée'));

        $service->submit($autre, $nom . ' deux', null, null, $preuve . ' <script>');
        $html = $view->render('staff.teams.requests', [
            'title' => 'Demandes de team',
            'active' => 'moderation',
            ...$service->queue(),
        ]);
        $test->assert('la file du staff rend les liens cliquables', str_contains($html, 'href="https://exemple.org/releases/1"'));
        $test->assert('les preuves sont échappées', str_contains($html, '&lt;script&gt;'));
    } finally {
        if ($slugCree !== null) {
            $connection->execute('DELETE FROM `teams` WHERE `slug` = :slug', ['slug' => $slugCree]);
        }

        $connection->execute(
            'DELETE FROM `moderation_log` WHERE `staff_id` = :id',
            ['id' => $staff],
        );
        $connection->execute(
            'DELETE FROM `users` WHERE `id` IN (:a, :b, :c)',
            ['a' => $demandeur, 'b' => $autre, 'c' => $staff],
        );
    }
};
