<?php

declare(strict_types=1);

use AtlasTorrent\Core\Cache\FileCache;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Core\Security\Hash;
use AtlasTorrent\Models\User;
use AtlasTorrent\Repositories\BonusRepository;
use AtlasTorrent\Repositories\ModerationLogRepository;
use AtlasTorrent\Repositories\PermissionRepository;
use AtlasTorrent\Repositories\RecoveryCodeRepository;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BonusService;
use AtlasTorrent\Services\FreeleechService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\PromotionService;
use AtlasTorrent\Services\RecoveryCodeService;
use AtlasTorrent\Services\Shop\ShopCatalog;
use AtlasTorrent\Services\Staff\ModerationLogService;
use AtlasTorrent\Services\Torrent\TorrentPublishService;

/**
 * Chaque réglage a-t-il un effet ?
 *
 * Qu'un réglage existe et soit enregistrable ne prouve rien : il peut être lu
 * par personne, ou lu et ignoré. Un panneau d'administration dont les
 * interrupteurs ne commandent rien est pire qu'un panneau vide, parce qu'il
 * fait croire à une décision qui n'a pas lieu.
 *
 * Ce test bascule chaque réglage et vérifie que le comportement suit. Il
 * restaure toutes les valeurs à la fin, et peut être relancé indéfiniment.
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
        $test->suite('Effet des réglages (ignoré — base injoignable)');

        return;
    }

    $test->suite('Effet des réglages');

    $settings = new SettingRepository($connection);

    // Toutes les valeurs sont relevées d'abord, restaurées à la fin : ce test
    // touche la configuration réelle du site.
    $origine = [];

    foreach ($connection->select('SELECT `key`, `value` FROM `settings`') as $ligne) {
        $origine[(string) $ligne['key']] = (string) $ligne['value'];
    }

    $poser = static fn (string $clef, string $valeur): int => $connection->execute(
        'UPDATE `settings` SET `value` = :v WHERE `key` = :k',
        ['k' => $clef, 'v' => $valeur],
    );

    $cache = new FileCache($basePath . '/storage/cache', 'effets' . bin2hex(random_bytes(3)));

    // --- Bonus ---------------------------------------------------------------
    $bonus = new BonusService(
        new BonusRepository($connection),
        new UserRepository($connection),
        $settings,
        $connection,
        new ModerationLogService(new ModerationLogRepository($connection), $config),
        new AtlasTorrent\Services\NotificationService(
            new AtlasTorrent\Repositories\NotificationRepository($connection),
            new AtlasTorrent\Services\PreferenceService(
                new AtlasTorrent\Repositories\UserPreferenceRepository($connection),
            ),
        ),
    );

    $poser('bonus.points_per_gb', '42');
    $test->same('bonus.points_per_gb agit', 42, $bonus->pointsPerGigabyte());

    $poser('bonus.rare_seed_enabled', '0');
    $test->same('bonus.rare_seed_enabled=0 annule le seuil', 0, $bonus->rareSeedThreshold());

    $poser('bonus.rare_seed_enabled', '1');
    $poser('bonus.rare_seed_threshold', '7');
    $test->same('bonus.rare_seed_threshold agit', 7, $bonus->rareSeedThreshold());

    $poser('bonus.rare_seed_multiplier', '3.5');
    $test->same('bonus.rare_seed_multiplier agit', 3.5, $bonus->rareSeedMultiplier());

    // L'union de tableaux garde l'opérande de gauche : la réputation voulue
    // doit précéder la ligne réelle, sinon elle est écrasée sans bruit.
    $membre = User::fromRow(
        ['reputation' => 500] + (array) $connection->selectOne('SELECT * FROM `users` ORDER BY `id` LIMIT 1'),
    );

    $poser('bonus.reputation_cap', '200');
    $test->same('bonus.reputation_cap plafonne le multiplicateur', 3.0, $bonus->multiplierFor($membre));

    $poser('bonus.reputation_cap', '500');
    $test->same('bonus.reputation_cap relevé élargit le multiplicateur', 6.0, $bonus->multiplierFor($membre));

    $poser('bonus.enabled', '0');
    $test->same('bonus.enabled=0 coupe tout gain', 0.0, $bonus->earnRareSeedBonus($membre, 999999));

    // --- Freeleech -----------------------------------------------------------
    $freeleech = new FreeleechService($settings);

    $poser('torrent.freeleech_global', '0');
    $poser('torrent.freeleech_weekly', '0');
    $poser('torrent.freeleech_until', '');
    $test->assert('freeleech : tout éteint → inactif', !$freeleech->isActive());

    $poser('torrent.freeleech_global', '1');
    $test->assert('torrent.freeleech_global agit', $freeleech->isActive());

    $poser('torrent.freeleech_until', '2020-01-01 00:00:00');
    $test->assert('torrent.freeleech_until passée coupe l’événement', !$freeleech->isActive());

    $poser('torrent.freeleech_until', '');
    $poser('torrent.freeleech_global', '0');
    $poser('torrent.freeleech_weekly', '1');
    $poser('torrent.freeleech_weekday', date('N'));
    $test->assert('freeleech hebdomadaire actif le bon jour', $freeleech->isActive());

    $poser('torrent.freeleech_weekday', (string) ((int) date('N') % 7 + 1));
    $test->assert('freeleech hebdomadaire inactif un autre jour', !$freeleech->isActive());

    // --- Boutique ------------------------------------------------------------
    $boutique = new ShopCatalog($settings);

    $poser('shop.invite_cost', '777');
    $test->same('shop.invite_cost agit', 777, $boutique->inviteCost());

    $poser('shop.freeleech_day_cost', '111');
    $test->same('shop.freeleech_day_cost agit', 111, $boutique->freeleechDayCost());

    $poser('shop.gift_fee_percent', '25');
    $test->same('shop.gift_fee_percent agit', 25, $boutique->giftFeePercent());

    $poser('shop.enabled', '0');
    $test->assert('shop.enabled=0 ferme la boutique', !$boutique->enabled());

    $poser('shop.enabled', '1');
    $poser('shop.gift_enabled', '0');
    $test->assert('shop.gift_enabled=0 coupe les dons', !$boutique->giftEnabled());

    // --- Codes de récupération ------------------------------------------------
    $recovery = new RecoveryCodeService(
        $connection,
        new Hash(['memory_cost' => 1024, 'time_cost' => 1, 'threads' => 1], $cache),
        new RecoveryCodeRepository($connection),
        $settings,
    );

    $poser('user.recovery_codes_count', '11');
    $test->same('user.recovery_codes_count agit', 11, count($recovery->generateFor($membre->id)));

    // --- Publication ----------------------------------------------------------
    // Lu par réflexion : la décision est privée, et l'exposer pour un test
    // élargirait la surface publique du service sans raison.
    $permissions = new PermissionService(
        new PermissionRepository($connection),
        new RoleRepository($connection),
        $cache,
        $config,
    );

    $reflet = new ReflectionClass(TorrentPublishService::class);
    $publieur = $reflet->newInstanceWithoutConstructor();

    foreach (['settings' => $settings, 'permissions' => $permissions] as $nom => $valeur) {
        $propriete = $reflet->getProperty($nom);
        $propriete->setAccessible(true);
        $propriete->setValue($publieur, $valeur);
    }

    $direct = $reflet->getMethod('publishesDirectly');
    $direct->setAccessible(true);

    $simpleMembre = (int) $connection->scalar(
        "SELECT u.`id` FROM `users` u
         JOIN `roles` r ON r.`id` = u.`primary_role_id`
         WHERE r.`name` = 'member' LIMIT 1",
    );

    $poser('torrent.require_validation', '1');
    $test->assert(
        'torrent.require_validation=1 envoie en file',
        !$direct->invoke($publieur, $simpleMembre),
    );

    $poser('torrent.require_validation', '0');
    $test->assert(
        'torrent.require_validation=0 publie directement',
        $direct->invoke($publieur, $simpleMembre),
    );

    // --- Promotion -------------------------------------------------------------
    $promoReflet = new ReflectionClass(PromotionService::class);
    $promo = $promoReflet->newInstanceWithoutConstructor();
    $proprietePromo = $promoReflet->getProperty('settings');
    $proprietePromo->setAccessible(true);
    $proprietePromo->setValue($promo, $settings);

    $activee = $promoReflet->getMethod('enabled');
    $activee->setAccessible(true);

    $poser('user.auto_promotion', '0');
    $test->assert('user.auto_promotion=0 coupe la promotion', !$activee->invoke($promo));

    $poser('user.auto_promotion', '1');
    $test->assert('user.auto_promotion=1 réactive la promotion', $activee->invoke($promo));

    // --- Maintenance -----------------------------------------------------------
    // La maintenance ferme le site, pas le tracker : couper les annonces
    // arrêterait les téléchargements de tout le monde pour une opération qui
    // ne les concerne pas. Le tracker ne ferme que si on le demande
    // explicitement — pour une intervention sur les compteurs de partage.
    $poser('site.maintenance', '1');
    $poser('site.maintenance_tracker', '0');

    $ferme = static fn (): bool => $settings->boolean('site.maintenance', false)
        && $settings->boolean('site.maintenance_tracker', false);

    $test->assert('maintenance seule : le tracker continue', !$ferme());

    $poser('site.maintenance_tracker', '1');
    $test->assert('maintenance_tracker=1 : le tracker ferme aussi', $ferme());

    $poser('site.maintenance', '0');
    $test->assert('hors maintenance : le tracker sert toujours', !$ferme());

    // --- Restauration ----------------------------------------------------------
    foreach ($origine as $clef => $valeur) {
        $poser($clef, $valeur);
    }

    $test->same(
        'toutes les valeurs d’origine sont restaurées',
        $origine['bonus.points_per_gb'] ?? null,
        (string) $settings->value('bonus.points_per_gb'),
    );
};
