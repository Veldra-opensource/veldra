<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\ModerationLogRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Services\Staff\ModerationLogService;
use AtlasTorrent\Services\Staff\SiteSettingsService;

/**
 * Enregistrement des paramètres du site.
 *
 * Le formulaire n'a jamais rien enregistré : ses champs portaient la clé
 * telle quelle (`site.invite_only`), et PHP remplace les points par des tirets
 * bas dans les noms de premier niveau. Chaque clé arrivait méconnaissable, le
 * service ne la retrouvait pas en base, et il passait son chemin — sans erreur,
 * sans message, avec un « Aucun paramètre modifié » que personne ne lisait.
 *
 * Ce test garde les deux moitiés : la forme des noms de champs, et le fait
 * qu'une valeur reçue soit réellement écrite.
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
        $test->suite('Paramètres du site (ignoré — base injoignable)');

        return;
    }

    $test->suite('Paramètres du site');

    $settings = new SettingRepository($connection);
    $service = new SiteSettingsService(
        $settings,
        new ModerationLogService(new ModerationLogRepository($connection), $config),
        new AtlasTorrent\Services\PermissionService(
            new AtlasTorrent\Repositories\PermissionRepository($connection),
            new AtlasTorrent\Repositories\RoleRepository($connection),
            new AtlasTorrent\Core\Cache\FileCache(
                $basePath . '/storage/cache',
                'settingstest' . bin2hex(random_bytes(3)),
            ),
            $config,
        ),
    );

    // --- La forme des noms de champs -----------------------------------------
    // Reproduit ce que PHP fait d'un corps de formulaire. C'est le cœur du
    // défaut : sans les crochets, la clé est mutilée avant même d'arriver au
    // contrôleur.
    parse_str('site.invite_only=1&bonus.points_per_gb=10', $plat);
    $test->assert(
        'un nom de champ pointé est mutilé par PHP',
        !isset($plat['site.invite_only']) && isset($plat['site_invite_only']),
    );

    parse_str('reglages[site.invite_only]=1&reglages[bonus.points_per_gb]=10', $tableau);
    $test->assert(
        'la notation tableau préserve la clé',
        isset($tableau['reglages']['site.invite_only'], $tableau['reglages']['bonus.points_per_gb']),
    );

    // Toutes les clés réellement déclarées doivent survivre au trajet.
    $clefs = array_map(
        static fn (array $row): string => (string) $row['key'],
        $connection->select('SELECT `key` FROM `settings`'),
    );

    $corps = implode('&', array_map(
        static fn (string $k): string => 'reglages[' . urlencode($k) . ']=x',
        $clefs,
    ));

    parse_str($corps, $recu);
    $perdues = array_values(array_diff($clefs, array_keys($recu['reglages'] ?? [])));

    $test->same('aucune clé de réglage n’est perdue en chemin', [], $perdues);

    // --- L'écriture ----------------------------------------------------------
    // Un auteur réel : le journal d'audit référence `users`, et un identifiant
    // inventé serait refusé par la clé étrangère.
    $staffId = (int) $connection->scalar('SELECT `id` FROM `users` ORDER BY `id` LIMIT 1');

    $clef = 'site.invite_only';
    $avant = (string) $settings->value($clef);
    $bascule = $avant === '1' ? '0' : '1';

    $ecrits = $service->save($staffId, [$clef => $bascule]);

    $test->same('la valeur est enregistrée', 1, $ecrits);
    $test->same('la base porte la nouvelle valeur', $bascule, (string) $settings->value($clef));

    // Une valeur identique ne compte pas comme une modification : le journal
    // d'audit ne doit pas se remplir de lignes sans changement.
    $test->same('une valeur inchangée n’est pas réécrite', 0, $service->save($staffId, [$clef => $bascule]));

    // Une clé inconnue est ignorée : le formulaire ne doit pas pouvoir créer
    // de réglage, seulement modifier ceux qui existent.
    $test->same(
        'une clé inconnue est ignorée',
        0,
        $service->save($staffId, ['clef.qui.nexiste.pas' => '1']),
    );

    // --- Remise en état ------------------------------------------------------
    $service->save($staffId, [$clef => $avant]);
    $test->same('valeur d’origine restaurée', $avant, (string) $settings->value($clef));

    $connection->execute(
        "DELETE FROM `moderation_log` WHERE `action` = 'settings.changed' AND `staff_id` = :id",
        ['id' => $staffId],
    );
};
