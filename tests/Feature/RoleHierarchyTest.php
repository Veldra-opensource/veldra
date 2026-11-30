<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;

/**
 * Cohérence de la hiérarchie des rôles.
 *
 * Un rôle supérieur ne doit jamais en pouvoir moins qu'un rôle inférieur. La
 * matrice des permissions est écrite par composition (`[...$member, …]`), et il
 * suffit de repartir du mauvais palier pour qu'un droit disparaisse en montant
 * — c'est exactement ce qui était arrivé à `user.invite`, qu'un Power User
 * détenait et qu'un Administrateur avait perdu.
 *
 * Le défaut ne se voit pas à la lecture : chaque ligne prise isolément semble
 * juste. Il ne se voit qu'en comparant les paliers, d'où ce test.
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
        $test->suite('Hiérarchie des rôles (ignoré — base injoignable)');

        return;
    }

    $test->suite('Hiérarchie des rôles');

    /**
     * La hiérarchie n'est pas une file mais un arbre : la progression
     * communautaire et le staff partent du même tronc puis divergent. Un
     * modérateur forum n'a pas à valider des torrents, et un super uploader
     * n'a pas à modérer le forum — les comparer serait exiger que chacun
     * sache faire le métier de l'autre.
     *
     * Chaque branche, elle, doit être croissante.
     *
     * Rôles écartés à dessein : VIP et Donateur n'ont aucun pouvoir propre,
     * les rôles de restriction en retirent volontairement, et « Développeur »
     * est un accès technique et non une étape de progression.
     *
     * @var array<string, array<int, string>>
     */
    $branches = [
        'progression communautaire' => [
            'newcomer', 'member', 'confirmed', 'power_user', 'uploader', 'super_uploader',
        ],
        'modération du forum' => [
            'power_user', 'forum_moderator', 'global_moderator', 'administrator', 'head_administrator',
        ],
        'modération des torrents' => [
            'power_user', 'torrent_moderator', 'global_moderator', 'administrator', 'head_administrator',
        ],
        'du catalogue au staff' => [
            'super_uploader', 'global_moderator', 'administrator', 'head_administrator',
        ],
    ];

    // Publier beaucoup ne donne pas autorité sur ce que publient les autres :
    // relire une file de validation est un acte de modération.


    $permissionsDe = static function (string $role) use ($connection): array {
        $rows = $connection->select(
            'SELECT p.`name`
             FROM `role_permissions` rp
             JOIN `roles` r ON r.`id` = rp.`role_id`
             JOIN `permissions` p ON p.`id` = rp.`permission_id`
             WHERE r.`name` = :role',
            ['role' => $role],
        );

        return array_column($rows, 'name');
    };

    foreach ($branches as $branche => $roles) {
        $precedent = null;
        $precedentNom = null;

        foreach ($roles as $role) {
            $permissions = $permissionsDe($role);

            if ($precedent !== null) {
                $test->same(
                    sprintf('%s : « %s » ne perd rien sur « %s »', $branche, $role, $precedentNom),
                    [],
                    array_values(array_diff($precedent, $permissions)),
                );
            }

            $precedent = $permissions;
            $precedentNom = $role;
        }
    }

    // --- Cloisonnement du staff ---------------------------------------------
    // Ce qui ouvre les tableaux de bord « Modération » et « Administration » :
    // les mêmes listes que la barre latérale et que leurs contrôleurs.
    $ouvreModeration = ['torrent.validate', 'moderation.view_reports', 'moderation.warn', 'admin.access'];
    $ouvreAdministration = ['admin.access', 'admin.announcements', 'admin.settings', 'admin.maintenance'];

    foreach (['newcomer', 'member', 'confirmed', 'power_user', 'uploader', 'super_uploader'] as $ordinaire) {
        $permissions = $permissionsDe($ordinaire);

        $test->same(
            sprintf('« %s » n’ouvre pas la modération', $ordinaire),
            [],
            array_values(array_intersect($ouvreModeration, $permissions)),
        );

        $test->same(
            sprintf('« %s » n’ouvre pas l’administration', $ordinaire),
            [],
            array_values(array_intersect($ouvreAdministration, $permissions)),
        );
    }

    foreach (['forum_moderator', 'torrent_moderator', 'global_moderator'] as $moderateur) {
        $permissions = $permissionsDe($moderateur);

        $test->assert(
            sprintf('« %s » ouvre la modération', $moderateur),
            array_intersect($ouvreModeration, $permissions) !== [],
        );

        // Un modérateur n'entre pas dans l'administration : c'est la frontière
        // entre « faire respecter les règles » et « décider des règles ».
        $test->same(
            sprintf('« %s » n’ouvre pas l’administration', $moderateur),
            [],
            array_values(array_intersect($ouvreAdministration, $permissions)),
        );
    }

    foreach (['administrator', 'head_administrator'] as $admin) {
        $permissions = $permissionsDe($admin);

        $test->assert(
            sprintf('« %s » ouvre la modération', $admin),
            array_intersect($ouvreModeration, $permissions) !== [],
        );

        $test->assert(
            sprintf('« %s » ouvre l’administration', $admin),
            array_intersect($ouvreAdministration, $permissions) !== [],
        );
    }

    // Le cas concret qui a motivé ce test.
    $test->assert(
        'un administrateur peut inviter',
        in_array('user.invite', $permissionsDe('administrator'), true),
    );

    $test->assert(
        'un modérateur global peut inviter',
        in_array('user.invite', $permissionsDe('global_moderator'), true),
    );

    // --- Qui peut sanctionner qui ------------------------------------------
    // DATABASE.md exige une priorité *strictement* supérieure. La comparaison
    // employée par l'administration acceptait l'égalité : deux modérateurs de
    // même rang pouvaient se restreindre l'un l'autre, ce qu'aucun écran
    // n'aurait révélé.
    $permissionService = new \AtlasTorrent\Services\PermissionService(
        new \AtlasTorrent\Repositories\PermissionRepository($connection),
        new \AtlasTorrent\Repositories\RoleRepository($connection),
        new \AtlasTorrent\Core\Cache\FileCache($basePath . '/storage/cache', 'hierarchie-test'),
        $config,
    );

    $roleId = static fn (string $nom): int => (int) $connection->scalar(
        'SELECT `id` FROM `roles` WHERE `name` = :n',
        ['n' => $nom],
    );

    $moderateur = $roleId('global_moderator');

    $test->assert(
        'deux rôles de même rang ne se sanctionnent pas',
        !$permissionService->outranks($moderateur, $moderateur),
    );

    $test->assert(
        'un administrateur sanctionne un modérateur',
        $permissionService->outranks($roleId('administrator'), $moderateur),
    );

    $test->assert(
        'un modérateur ne sanctionne pas un administrateur',
        !$permissionService->outranks($moderateur, $roleId('administrator')),
    );

    // --- Qui peut nommer qui ------------------------------------------------
    // Accorder suit la même règle, sauf qu'un propriétaire peut nommer un autre
    // propriétaire : sinon personne ne le pourrait depuis le site (403).
    $proprietaire = $roleId('owner');

    $test->assert(
        'un propriétaire nomme un autre propriétaire',
        $permissionService->canGrant($proprietaire, $proprietaire),
    );

    $test->assert(
        'un chef administrateur ne nomme pas de propriétaire',
        !$permissionService->canGrant($roleId('head_administrator'), $proprietaire),
    );

    $test->assert(
        'un administrateur ne nomme pas un autre administrateur',
        !$permissionService->canGrant($roleId('administrator'), $roleId('administrator')),
    );

    $test->assert(
        'un propriétaire nomme un chef administrateur',
        $permissionService->canGrant($proprietaire, $roleId('head_administrator')),
    );

    // Le garde-fou de l'administration doit s'appuyer sur cette règle et non
    // sur une comparaison recopiée à côté.
    $test->assert(
        'l’administration passe par la règle de hiérarchie',
        str_contains(
            (string) file_get_contents($basePath . '/app/Services/Staff/AdminUserService.php'),
            'outranks(',
        ),
    );
};
