<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\BonusRepository;
use AtlasTorrent\Repositories\GameRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BonusService;
use AtlasTorrent\Services\Games\GameCatalog;
use AtlasTorrent\Services\Games\GameService;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\PreferenceService;
use AtlasTorrent\Services\Staff\ModerationLogService;
use AtlasTorrent\Repositories\ModerationLogRepository;
use AtlasTorrent\Repositories\ModuleBanRepository;
use AtlasTorrent\Repositories\NotificationRepository;
use AtlasTorrent\Repositories\UserPreferenceRepository;

/**
 * Mini-jeux : débit des points bonus et gains, contre la base réelle.
 *
 * Ce qui compte ici n'est pas qu'une partie aboutisse, mais qu'elle ne puisse
 * pas aboutir sans solde — un débit qui s'écrit alors que le compte est à sec
 * rend la monnaie du site fictive. Le RTP < 100 % est aussi vérifié : sur un
 * grand nombre de parties, les jeux consomment des points.
 *
 * La suite nettoie ses comptes et restaure les réglages : elle peut être
 * relancée indéfiniment.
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
        $test->suite('Mini-jeux (ignoré — base injoignable)');

        return;
    }

    $test->suite('Mini-jeux');

    $settings = new SettingRepository($connection);
    $users = new UserRepository($connection);
    $ledger = new BonusRepository($connection);
    $journal = new ModerationLogService(
        new ModerationLogRepository($connection),
        $config,
    );
    $bonus = new BonusService(
        $ledger,
        $users,
        $settings,
        $connection,
        $journal,
        new NotificationService(
            new NotificationRepository($connection),
            new PreferenceService(
                new UserPreferenceRepository($connection),
            ),
        ),
    );
    $catalog = new GameCatalog($settings);
    $games = new GameService($connection, $catalog, $bonus, $ledger, $users, $settings, new ModuleBanRepository($connection), new GameRepository($connection));

    // Réglages figés pour des résultats déterministes ; restaurés à la fin.
    $valeurs = [
        'games.enabled' => '1',
        'games.coinflip_cost' => '10',
        'games.dice_cost' => '20',
        'games.roulette_cost' => '25',
        'games.slots_cost' => '15',
        'games.mines_cost' => '30',
        'games.crash_cost' => '20',
        'games.plinko_cost' => '15',
        'games.scratch_cost' => '20',
        'games.blackjack_cost' => '30',
        'games.wheel_cost' => '25',
        'games.higher_lower_cost' => '15',
        'games.keno_cost' => '20',
        'games.lucky_boxes_cost' => '25',
        'games.video_poker_cost' => '30',
        'games.baccarat_cost' => '25',
        'games.sic_bo_cost' => '20',
        'games.dragon_tiger_cost' => '15',
        'games.limbo_cost' => '10',
        'games.tower_cost' => '25',
        'games.dice_ou_cost' => '10',
        'games.rps_cost' => '10',
        'games.memory_cost' => '20',
        'games.bingo_cost' => '20',
        'games.coin_pusher_cost' => '15',
        'games.jackpot_cost' => '50',
        'games.battle_cost' => '30',
        'games.tournament_cost' => '100',
    ];

    $saved = [];

    foreach ($valeurs as $clef => $valeur) {
        $saved[$clef] = $settings->value($clef);
        $connection->execute(
            'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`)
             VALUES (:k, :v, "string", "games", 0)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            ['k' => $clef, 'v' => $valeur],
        );
    }

    $roleId = (int) $connection->scalar(
        'SELECT `id` FROM `roles` WHERE `name` = :n',
        ['n' => 'member'],
    );

    $crees = [];

    $creer = static function (float $points, int $restriction = 0) use ($connection, $roleId, $ledger, $bonus, &$crees): int {
        $username = 'gametest_' . bin2hex(random_bytes(4));
        $connection->execute(
            'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`, `restriction_level`)
             VALUES (:u, :c, :p, :s, :k, :r, :rl)',
            [
                'u' => $username,
                'c' => UserRepository::canonicalize($username),
                'p' => password_hash('x', PASSWORD_DEFAULT),
                's' => password_hash('x', PASSWORD_DEFAULT),
                'k' => bin2hex(random_bytes(32)),
                'r' => $roleId,
                'rl' => $restriction,
            ],
        );

        $id = (int) $connection->scalar(
            'SELECT `id` FROM `users` WHERE `username_canonical` = :c',
            ['c' => UserRepository::canonicalize($username)],
        );

        if ($points > 0) {
            $ledger->record($id, $points, BonusService::REASON_GRANT, BonusService::SUBJECT_STAFF, null);
            $bonus->refresh($id);
        }

        $crees[] = $id;

        return $id;
    };

    $solde = static fn (int $id): float => (float) $connection->scalar(
        'SELECT `bonus_points` FROM `users` WHERE `id` = :id',
        ['id' => $id],
    );

    // --- Pile ou Face --------------------------------------------------------
    $joueur = $creer(100.0);
    $resultat = $games->play($joueur, GameCatalog::COINFLIP, 'pile');

    $test->assert('pile ou face : partie jouée', $resultat['ok']);
    $test->same('pile ou face : coût débité', 10, $resultat['cost']);

    // Le solde a varié : soit -10 (perdu), soit -10 + 18 (gagné).
    $apres = $solde($joueur);
    $test->assert(
        'pile ou face : solde mis à jour',
        $apres === 90.0 || $apres === 108.0,
    );

    // --- Dés -----------------------------------------------------------------
    $joueurDes = $creer(100.0);
    $resultat = $games->play($joueurDes, GameCatalog::DICE, '7');

    $test->assert('dés : partie jouée', $resultat['ok']);
    $test->same('dés : coût de 20', 20, $resultat['cost']);

    // Dés : 2 dés, somme 2-12. Le 7 paie 5,5× la mise (110). Soit -20 (perdu), soit -20 + 110 (gagné).
    $apresDes = $solde($joueurDes);
    $test->assert(
        'dés : solde mis à jour',
        $apresDes === 80.0 || $apresDes === 190.0,
    );

    // --- Roulette ------------------------------------------------------------
    $joueurRoulette = $creer(100.0);
    $resultat = $games->play($joueurRoulette, GameCatalog::ROULETTE, 'rouge');

    $test->assert('roulette : partie jouée', $resultat['ok']);
    $test->same('roulette : coût de 25', 25, $resultat['cost']);

    $apresRoulette = $solde($joueurRoulette);
    $test->assert(
        'roulette : solde mis à jour',
        $apresRoulette === 75.0 || $apresRoulette === 120.0,
    );

    // Le vert paie 8× : test dédié pour vérifier le gros lot.
    // 1/37 de chance → il faut assez de points pour tenir jusqu'au gain.
    $joueurVert = $creer(50000.0);
    $tentatives = 0;
    $gagneVert = false;

    while ($tentatives < 600 && !$gagneVert) {
        $r = $games->play($joueurVert, GameCatalog::ROULETTE, 'vert');
        if ($r['ok'] && $r['reward'] > 0) {
            $gagneVert = true;
        }
        ++$tentatives;
    }

    $test->assert('roulette : le vert peut rapporter', $gagneVert);

    // Pari sur un numéro précis (num:XX) : gain ×35
    $joueurNum = $creer(50000.0);
    $tentativesNum = 0;
    $gagneNum = false;

    while ($tentativesNum < 600 && !$gagneNum) {
        $r = $games->play($joueurNum, GameCatalog::ROULETTE, 'num:17');
        if ($r['ok'] && $r['reward'] > 0) {
            $gagneNum = true;
            $test->same('roulette : numéro gagnant paie 35×', 25 * 35, $r['reward']);
        }
        ++$tentativesNum;
    }

    $test->assert('roulette : un numéro peut rapporter ×35', $gagneNum);

    // Numéro invalide
    $refusNum = $games->play($joueurNum, GameCatalog::ROULETTE, 'num:37');
    $test->assert('roulette : numéro 37 refusé', !$refusNum['ok']);

    // --- Machine à sous ------------------------------------------------------
    $joueurSlots = $creer(100.0);
    $resultat = $games->play($joueurSlots, GameCatalog::SLOTS);

    $test->assert('slots : partie jouée', $resultat['ok']);
    $test->same('slots : coût de 15', 15, $resultat['cost']);

    $apresSlots = $solde($joueurSlots);
    // Rien : 85. 2 identiques (0,3× = 5) : 90. 3 identiques (6× = 90) : 175.
    $test->assert(
        'slots : solde mis à jour',
        in_array($apresSlots, [85.0, 90.0, 175.0], true),
    );

    // --- Mines (interactif) ---------------------------------------------------
    // Niveau 1 : 5×5, 3 mines, ×1,12 par case sûre
    $joueurMines = $creer(1000.0);
    $resultat = $games->play($joueurMines, GameCatalog::MINES, '1');

    $test->assert('mines : partie démarrée', $resultat['ok']);
    $test->same('mines : coût de 30', 30, $resultat['cost']);
    $test->assert('mines : game_id présent', isset($resultat['data']['game_id']) && $resultat['data']['game_id'] > 0);
    $test->same('mines : grille 5×5', 5, $resultat['data']['grid_size']);
    $test->same('mines : 3 mines', 3, $resultat['data']['mine_count']);
    $test->assert('mines : pas de mines révélées au départ', !isset($resultat['data']['mines']));

    $apresMinesStart = $solde($joueurMines);
    $test->same('mines : coût débité au démarrage', 970.0, $apresMinesStart);

    // Niveau invalide
    $refusMines0 = $games->play($joueurMines, GameCatalog::MINES, '0');
    $test->assert('mines : niveau 0 refusé', !$refusMines0['ok']);
    $refusMines4 = $games->play($joueurMines, GameCatalog::MINES, '4');
    $test->assert('mines : niveau 4 refusé', !$refusMines4['ok']);

    // Double partie active refusée
    $refusDouble = $games->play($joueurMines, GameCatalog::MINES, '2');
    $test->assert('mines : double partie active refusée', !$refusDouble['ok']);

    // Révéler une case : soit sûre, soit mine
    $gameId = (int) $resultat['data']['game_id'];
    $reveal = $games->revealMines($joueurMines, $gameId, 0);
    $test->assert('mines : révélation exécutée', $reveal['ok']);
    $test->assert('mines : position révélée', isset($reveal['data']['position']));

    if ($reveal['data']['is_mine']) {
        // Mine touchée : partie terminée, solde inchangé (déjà débité)
        $test->same('mines : statut exploded', 'exploded', $reveal['data']['status']);
        $test->assert('mines : mines révélées après explosion', isset($reveal['data']['mines']));
        $test->same('mines : solde inchangé après mine', 970.0, $solde($joueurMines));
    } else {
        // Case sûre : multiplier augmenté
        $test->same('mines : statut active', 'active', $reveal['data']['status']);
        $test->assert('mines : multiplier > 1 après case sûre', $reveal['data']['multiplier'] > 1.0);

        // Encaisser
        $cashout = $games->cashoutMines($joueurMines, $gameId);
        $test->assert('mines : encaissement réussi', $cashout['ok']);
        $test->assert('mines : reward > 0 après encaissement', $cashout['reward'] > 0);
        $test->same('mines : statut cashed_out', 'cashed_out', $cashout['data']['status']);
        $test->assert('mines : solde augmenté après encaissement', $solde($joueurMines) > 970.0);
    }

    // Niveau 2 : 6×6, 6 mines
    $joueurMines2 = $creer(1000.0);
    $r2 = $games->play($joueurMines2, GameCatalog::MINES, '2');
    $test->assert('mines : niveau 2 démarré', $r2['ok']);
    $test->same('mines : grille 6×6', 6, $r2['data']['grid_size']);
    $test->same('mines : 6 mines', 6, $r2['data']['mine_count']);

    // Niveau 3 : 7×7, 10 mines
    $joueurMines3 = $creer(1000.0);
    $r3 = $games->play($joueurMines3, GameCatalog::MINES, '3');
    $test->assert('mines : niveau 3 démarré', $r3['ok']);
    $test->same('mines : grille 7×7', 7, $r3['data']['grid_size']);
    $test->same('mines : 10 mines', 10, $r3['data']['mine_count']);

    // --- Crash ----------------------------------------------------------------
    $joueurCrash = $creer(100.0);
    $resultat = $games->play($joueurCrash, GameCatalog::CRASH, '2');

    $test->assert('crash : partie jouée', $resultat['ok']);
    $test->same('crash : coût de 20', 20, $resultat['cost']);
    $test->assert('crash : crash_point présent', isset($resultat['data']['crash_point']));

    $apresCrash = $solde($joueurCrash);
    // Soit perdu (-20 → 80), soit gagné (20 × 2 = 40 → 120)
    $test->assert(
        'crash : solde cohérent',
        $apresCrash === 80.0 || $apresCrash === 120.0,
    );

    // Crash : choix hors bornes
    $refusCrashLow = $games->play($joueurCrash, GameCatalog::CRASH, '1.0');
    $test->assert('crash : 1.0 refusé', !$refusCrashLow['ok']);
    $refusCrashHigh = $games->play($joueurCrash, GameCatalog::CRASH, '11');
    $test->assert('crash : 11 refusé', !$refusCrashHigh['ok']);

    // --- Plinko ---------------------------------------------------------------
    $joueurPlinko = $creer(100.0);
    $resultat = $games->play($joueurPlinko, GameCatalog::PLINKO);

    $test->assert('plinko : partie jouée', $resultat['ok']);
    $test->same('plinko : coût de 15', 15, $resultat['cost']);
    $test->assert('plinko : position présente', isset($resultat['data']['position']));
    $test->assert('plinko : position entre 0 et 10', $resultat['data']['position'] >= 0 && $resultat['data']['position'] <= 10);

    $apresPlinko = $solde($joueurPlinko);
    // ×0.2 à ×5 : solde entre 100-15+3=88 et 100-15+75=160, ×1 = 100 (remboursement)
    $test->assert('plinko : solde cohérent', $apresPlinko >= 88.0 && $apresPlinko <= 160.0);

    // --- Scratch --------------------------------------------------------------
    $joueurScratch = $creer(100.0);
    $resultat = $games->play($joueurScratch, GameCatalog::SCRATCH);

    $test->assert('scratch : partie jouée', $resultat['ok']);
    $test->same('scratch : coût de 20', 20, $resultat['cost']);
    $test->assert('scratch : grille 9 cases', count($resultat['data']['grid']) === 9);

    $apresScratch = $solde($joueurScratch);
    // Soit perdu (-20 → 80), soit gagné (20 × 4,5 = 90 → 170)
    $test->assert(
        'scratch : solde cohérent',
        $apresScratch === 80.0 || $apresScratch === 170.0,
    );

    // --- Blackjack ------------------------------------------------------------
    $joueurBj = $creer(100.0);
    $resultat = $games->play($joueurBj, GameCatalog::BLACKJACK, 'stand');

    $test->assert('blackjack : partie jouée', $resultat['ok']);
    $test->same('blackjack : coût de 30', 30, $resultat['cost']);
    $test->assert('blackjack : mains présentes', isset($resultat['data']['player']) && isset($resultat['data']['dealer']));

    $apresBj = $solde($joueurBj);
    // Perdu: 70. Gagné: 130. Égalité: 100 (remboursement)
    $test->assert(
        'blackjack : solde cohérent',
        $apresBj === 70.0 || $apresBj === 100.0 || $apresBj === 130.0,
    );

    // Blackjack : choix invalide
    $refusBj = $games->play($joueurBj, GameCatalog::BLACKJACK, 'fold');
    $test->assert('blackjack : fold refusé', !$refusBj['ok']);

    // --- Wheel ----------------------------------------------------------------
    $joueurWheel = $creer(100.0);
    $resultat = $games->play($joueurWheel, GameCatalog::WHEEL);

    $test->assert('wheel : partie jouée', $resultat['ok']);
    $test->same('wheel : coût de 25', 25, $resultat['cost']);
    $test->assert('wheel : segment 0-7', $resultat['data']['segment'] >= 0 && $resultat['data']['segment'] <= 7);

    $apresWheel = $solde($joueurWheel);
    // ×0 → 75, ×1 → 100 (remboursement), ×1.5 → 113, ×2 → 125, ×2.5 → 138
    $test->assert('wheel : solde cohérent', $apresWheel >= 75.0 && $apresWheel <= 138.0);

    // --- Higher / Lower -------------------------------------------------------
    $joueurHl = $creer(100.0);
    $resultat = $games->play($joueurHl, GameCatalog::HIGHER_LOWER, 'higher');

    $test->assert('higher/lower : partie jouée', $resultat['ok']);
    $test->same('higher/lower : coût de 15', 15, $resultat['cost']);
    $test->assert('higher/lower : cartes 1-100', $resultat['data']['card1'] >= 1 && $resultat['data']['card1'] <= 100);

    $apresHl = $solde($joueurHl);
    // Soit perdu (-15 → 85), soit gagné (15 × 1.8 = 27 → 112)
    $test->assert(
        'higher/lower : solde cohérent',
        $apresHl === 85.0 || $apresHl === 112.0,
    );

    // Higher/Lower : choix invalide
    $refusHl = $games->play($joueurHl, GameCatalog::HIGHER_LOWER, 'same');
    $test->assert('higher/lower : same refusé', !$refusHl['ok']);

    // --- Keno -----------------------------------------------------------------
    $joueurKeno = $creer(100.0);
    $resultat = $games->play($joueurKeno, GameCatalog::KENO, '1,5,10,20,40');

    $test->assert('keno : partie jouée', $resultat['ok']);
    $test->same('keno : coût de 20', 20, $resultat['cost']);
    $test->assert('keno : 20 numéros tirés', count($resultat['data']['drawn']) === 20);
    $test->assert('keno : matches 0-5', $resultat['data']['matches'] >= 0 && $resultat['data']['matches'] <= 5);

    $apresKeno = $solde($joueurKeno);
    // 0-2/5 : 80, 3/5 (mise rendue) : 100, 4/5 (×2,5) : 130, 5/5 (×10) : 280.
    $test->assert('keno : solde cohérent', in_array($apresKeno, [80.0, 100.0, 130.0, 280.0], true));

    // Keno : pas assez de numéros
    $refusKeno = $games->play($joueurKeno, GameCatalog::KENO, '1,2,3');
    $test->assert('keno : 3 numéros refusé', !$refusKeno['ok']);

    // Keno : numéros hors bornes
    $refusKenoHb = $games->play($joueurKeno, GameCatalog::KENO, '1,2,3,4,50');
    $test->assert('keno : 50 refusé', !$refusKenoHb['ok']);

    // --- Lucky Boxes ----------------------------------------------------------
    $joueurLb = $creer(100.0);
    $resultat = $games->play($joueurLb, GameCatalog::LUCKY_BOXES);

    $test->assert('lucky boxes : partie jouée', $resultat['ok']);
    $test->same('lucky box : coût de 25', 25, $resultat['cost']);
    $test->assert('lucky box : 3 coffres', count($resultat['data']['boxes']) === 3);

    $apresLb = $solde($joueurLb);
    $gainLb = (int) round(25 * array_sum($resultat['data']['boxes']));
    $test->same('lucky box : gain cohérent', $gainLb, $resultat['reward']);
    $test->same('lucky box : solde cohérent', 75.0 + $gainLb, $apresLb);

    // --- Video Poker ---------------------------------------------------------
    $joueurVp = $creer(1000.0);
    $resultat = $games->play($joueurVp, GameCatalog::VIDEO_POKER, 'keep:11111');

    $test->assert('video poker : partie jouée', $resultat['ok']);
    $test->same('video poker : coût de 30', 30, $resultat['cost']);
    $test->assert('video poker : main de 5 cartes', count($resultat['data']['hand']) === 5);
    $test->assert('video poker : nom de main présent', $resultat['data']['hand_name'] !== '');

    $apresVp = $solde($joueurVp);
    // Perdu : 970. Gagné : 970 + 30×mult. Le plus petit gain (paire valets+) = 45.
    $test->assert(
        'video poker : solde cohérent',
        $apresVp === 970.0 || $apresVp >= 1015.0,
    );

    // Garder partiellement (keep:10110) : remplacer 2 cartes
    $joueurVp2 = $creer(1000.0);
    $rVp2 = $games->play($joueurVp2, GameCatalog::VIDEO_POKER, 'keep:10110');
    $test->assert('video poker : tirage partiel accepté', $rVp2['ok']);

    // Format invalide
    $refusVp = $games->play($joueurVp2, GameCatalog::VIDEO_POKER, 'keep:12345');
    $test->assert('video poker : format invalide refusé', !$refusVp['ok']);

    // --- Baccarat ------------------------------------------------------------
    $joueurBac = $creer(1000.0);
    $resultat = $games->play($joueurBac, GameCatalog::BACCARAT, 'joueur');

    $test->assert('baccarat : partie jouée', $resultat['ok']);
    $test->same('baccarat : coût de 25', 25, $resultat['cost']);
    $test->assert('baccarat : total joueur présent', isset($resultat['data']['player_total']));
    $test->assert('baccarat : gagnant présent', in_array($resultat['data']['winner'], ['joueur', 'banque', 'egalite'], true));

    $apresBac = $solde($joueurBac);
    // Perdu : 975. Gagné joueur : 975 + 49 = 1024. Égalité parie joueur : 975.
    $test->assert('baccarat : solde cohérent', $apresBac === 975.0 || $apresBac === 1024.0);

    // Baccarat : choix invalide
    $refusBac = $games->play($joueurBac, GameCatalog::BACCARAT, 'tie');
    $test->assert('baccarat : choix invalide refusé', !$refusBac['ok']);

    // Baccarat : l'égalité paie 8× (test avec beaucoup de points)
    $joueurBacEg = $creer(50000.0);
    $tentativesEg = 0;
    $gagneEg = false;

    while ($tentativesEg < 600 && !$gagneEg) {
        $r = $games->play($joueurBacEg, GameCatalog::BACCARAT, 'egalite');
        if ($r['ok'] && $r['reward'] > 0) {
            $gagneEg = true;
            $test->same('baccarat : égalité paie 8×', 25 * 8, $r['reward']);
        }
        ++$tentativesEg;
    }

    $test->assert('baccarat : l\'égalité peut rapporter ×8', $gagneEg);

    // --- Sic Bo --------------------------------------------------------------
    $joueurSic = $creer(100.0);
    $resultat = $games->play($joueurSic, GameCatalog::SIC_BO, 'big');

    $test->assert('sic bo : partie jouée', $resultat['ok']);
    $test->same('sic bo : coût de 20', 20, $resultat['cost']);
    $test->assert('sic bo : 3 dés', count($resultat['data']['dice']) === 3);
    $test->assert('sic bo : somme 3-18', $resultat['data']['sum'] >= 3 && $resultat['data']['sum'] <= 18);

    $apresSic = $solde($joueurSic);
    // Perdu : 80. Gagné : 80 + 36 = 116.
    $test->assert('sic bo : solde cohérent', $apresSic === 80.0 || $apresSic === 116.0);

    // Sic Bo : triple précis (×150)
    $joueurSicTriple = $creer(100000.0);
    $tentativesTriple = 0;
    $gagneTriple = false;

    while ($tentativesTriple < 3000 && !$gagneTriple) {
        $r = $games->play($joueurSicTriple, GameCatalog::SIC_BO, 'specific_triple:6');
        if ($r['ok'] && $r['reward'] > 0) {
            $gagneTriple = true;
            $test->same('sic bo : triple précis paie 150×', 20 * 150, $r['reward']);
        }
        ++$tentativesTriple;
    }

    // Probabilité 1/216 : 3000 tentatives → échec ~0,0001 %
    $test->assert('sic bo : le triple précis peut rapporter ×150', $gagneTriple);

    // Sic Bo : pari invalide
    $refusSic = $games->play($joueurSic, GameCatalog::SIC_BO, 'impossible');
    $test->assert('sic bo : pari invalide refusé', !$refusSic['ok']);

    // --- Dragon Tiger --------------------------------------------------------
    $joueurDt = $creer(1000.0);
    $resultat = $games->play($joueurDt, GameCatalog::DRAGON_TIGER, 'dragon');

    $test->assert('dragon tiger : partie jouée', $resultat['ok']);
    $test->same('dragon tiger : coût de 15', 15, $resultat['cost']);
    $test->assert('dragon tiger : carte dragon 1-13', $resultat['data']['dragon'] >= 1 && $resultat['data']['dragon'] <= 13);
    $test->assert('dragon tiger : gagnant présent', in_array($resultat['data']['winner'], ['dragon', 'tiger', 'egalite'], true));

    $apresDt = $solde($joueurDt);
    // Perdu : 985. Gagné dragon : 985 + 29 = 1014. Égalité parie dragon : 985.
    $test->assert('dragon tiger : solde cohérent', $apresDt === 985.0 || $apresDt === 1014.0);

    // Dragon Tiger : choix invalide
    $refusDt = $games->play($joueurDt, GameCatalog::DRAGON_TIGER, 'poule');
    $test->assert('dragon tiger : choix invalide refusé', !$refusDt['ok']);

    // --- Limbo ---------------------------------------------------------------
    $joueurLimbo = $creer(1000.0);
    $resultat = $games->play($joueurLimbo, GameCatalog::LIMBO, '2');

    $test->assert('limbo : partie jouée', $resultat['ok']);
    $test->same('limbo : coût de 10', 10, $resultat['cost']);
    $test->assert('limbo : tirage présent', isset($resultat['data']['roll']));
    $test->assert('limbo : tirage ≥ 1', $resultat['data']['roll'] >= 1.0);

    $apresLimbo = $solde($joueurLimbo);
    // Cible 2 : tirage ≥ 2 → gain 20 (solde 1010), sinon 990.
    $test->assert('limbo : solde cohérent', $apresLimbo === 990.0 || $apresLimbo === 1010.0);

    // Limbo : cible hors bornes
    $refusLimbo1 = $games->play($joueurLimbo, GameCatalog::LIMBO, '1');
    $test->assert('limbo : cible 1 refusée', !$refusLimbo1['ok']);
    $refusLimbo101 = $games->play($joueurLimbo, GameCatalog::LIMBO, '101');
    $test->assert('limbo : cible 101 refusée', !$refusLimbo101['ok']);

    // --- Tower (interactif) ---------------------------------------------------
    $joueurTower = $creer(1000.0);
    $resultat = $games->play($joueurTower, GameCatalog::TOWER, '1');

    $test->assert('tower : partie démarrée', $resultat['ok']);
    $test->same('tower : coût de 25', 25, $resultat['cost']);
    $test->assert('tower : game_id présent', isset($resultat['data']['game_id']) && $resultat['data']['game_id'] > 0);
    $test->same('tower : 3 tuiles (niveau 1)', 3, $resultat['data']['tiles']);
    $test->same('tower : 1 piège (niveau 1)', 1, $resultat['data']['traps']);
    $test->same('tower : 8 étages', 8, $resultat['data']['floors']);
    $test->assert('tower : pièges jamais révélés au départ', !isset($resultat['data']['floor_traps']));

    $apresTowerStart = $solde($joueurTower);
    $test->same('tower : coût débité au démarrage', 975.0, $apresTowerStart);

    // Niveau invalide
    $refusTower0 = $games->play($joueurTower, GameCatalog::TOWER, '0');
    $test->assert('tower : niveau 0 refusé', !$refusTower0['ok']);
    $refusTower4 = $games->play($joueurTower, GameCatalog::TOWER, '4');
    $test->assert('tower : niveau 4 refusé', !$refusTower4['ok']);

    // Double partie active refusée
    $refusTowerDouble = $games->play($joueurTower, GameCatalog::TOWER, '2');
    $test->assert('tower : double partie active refusée', !$refusTowerDouble['ok']);

    // Révéler une tuile : soit sûre, soit piège
    $towerGameId = (int) $resultat['data']['game_id'];
    $revealTower = $games->revealTower($joueurTower, $towerGameId, 0);
    $test->assert('tower : révélation exécutée', $revealTower['ok']);

    if ($revealTower['data']['is_trap']) {
        // Piège : partie terminée, solde inchangé (déjà débité)
        $test->same('tower : statut exploded', 'exploded', $revealTower['data']['status']);
        $test->same('tower : solde inchangé après piège', 975.0, $solde($joueurTower));
    } else {
        // Tuile sûre : étage suivant
        $test->same('tower : statut active', 'active', $revealTower['data']['status']);
        $test->same('tower : étage 1 atteint', 1, $revealTower['data']['current_floor']);
        $test->assert('tower : multiplier > 1 après étage', $revealTower['data']['multiplier'] > 1.0);

        // Encaisser
        $cashoutTower = $games->cashoutTower($joueurTower, $towerGameId);
        $test->assert('tower : encaissement réussi', $cashoutTower['ok']);
        $test->assert('tower : reward > 0 après encaissement', $cashoutTower['reward'] > 0);
        $test->same('tower : statut cashed_out', 'cashed_out', $cashoutTower['data']['status']);
        $test->assert('tower : solde augmenté après encaissement', $solde($joueurTower) > 975.0);
    }

    // Niveau 2 : 4 tuiles, 2 pièges
    $joueurTower2 = $creer(1000.0);
    $rT2 = $games->play($joueurTower2, GameCatalog::TOWER, '2');
    $test->assert('tower : niveau 2 démarré', $rT2['ok']);
    $test->same('tower : 4 tuiles (niveau 2)', 4, $rT2['data']['tiles']);
    $test->same('tower : 2 pièges (niveau 2)', 2, $rT2['data']['traps']);

    // Niveau 3 : 5 tuiles, 3 pièges
    $joueurTower3 = $creer(1000.0);
    $rT3 = $games->play($joueurTower3, GameCatalog::TOWER, '3');
    $test->assert('tower : niveau 3 démarré', $rT3['ok']);
    $test->same('tower : 5 tuiles (niveau 3)', 5, $rT3['data']['tiles']);
    $test->same('tower : 3 pièges (niveau 3)', 3, $rT3['data']['traps']);

    // Partie inexistante
    $refusTowerGame = $games->revealTower($joueurTower, 999999999, 0);
    $test->assert('tower : partie inconnue refusée', !$refusTowerGame['ok']);

    // --- Dice Over/Under ------------------------------------------------------
    $joueurDu = $creer(1000.0);
    $resultat = $games->play($joueurDu, GameCatalog::DICE_OU, 'over:50');

    $test->assert('dice ou : partie jouée', $resultat['ok']);
    $test->same('dice ou : coût de 10', 10, $resultat['cost']);
    $test->assert('dice ou : tirage 0-100', $resultat['data']['roll'] >= 0 && $resultat['data']['roll'] <= 100);
    $test->same('dice ou : over', 'over', $resultat['data']['side']);
    $test->assert('dice ou : multiplier présent', $resultat['data']['multiplier'] > 1.0);

    $apresDu = $solde($joueurDu);
    // over:50 → multiplicateur 0,95 ÷ 0,5 = 1,9, gain floor(10 × 1,9) = 19.
    // Perdu : 990. Gagné : 1000 - 10 + 19 = 1009.
    $test->assert('dice ou : solde cohérent', $apresDu === 990.0 || $apresDu === 1009.0);

    // Format invalide
    $refusDu = $games->play($joueurDu, GameCatalog::DICE_OU, 'over:99');
    $test->assert('dice ou : seuil 99 refusé', !$refusDu['ok']);
    $refusDu2 = $games->play($joueurDu, GameCatalog::DICE_OU, 'middle:50');
    $test->assert('dice ou : format invalide refusé', !$refusDu2['ok']);

    // --- Pierre-Feuille-Ciseaux ----------------------------------------------
    $joueurRps = $creer(1000.0);
    $resultat = $games->play($joueurRps, GameCatalog::RPS, 'pierre');

    $test->assert('pfc : partie jouée', $resultat['ok']);
    $test->same('pfc : coût de 10', 10, $resultat['cost']);
    $test->assert('pfc : résultat présent', in_array($resultat['data']['result'], ['win', 'lose', 'tie'], true));
    $test->assert('pfc : coup du bot valide', in_array($resultat['data']['bot'], ['pierre', 'feuille', 'ciseaux'], true));

    $apresRps = $solde($joueurRps);
    // Perdu : 990. Gagné : 1008. Égalité (remboursement) : 1000.
    $test->assert('pfc : solde cohérent', $apresRps === 990.0 || $apresRps === 1000.0 || $apresRps === 1008.0);

    // PFC : choix invalide
    $refusRps = $games->play($joueurRps, GameCatalog::RPS, 'puits');
    $test->assert('pfc : choix invalide refusé', !$refusRps['ok']);

    // --- Memory ---------------------------------------------------------------
    $joueurMem = $creer(1000.0);
    $resultat = $games->play($joueurMem, GameCatalog::MEMORY);

    $test->assert('memory : partie jouée', $resultat['ok']);
    $test->same('memory : coût de 20', 20, $resultat['cost']);
    $test->assert('memory : 12 cartes', count($resultat['data']['cards']) === 12);
    $test->assert('memory : tentatives 6-15', $resultat['data']['attempts'] >= 6 && $resultat['data']['attempts'] <= 15);
    $test->assert('memory : multiplier 0-1,85', $resultat['data']['multiplier'] >= 0.0 && $resultat['data']['multiplier'] <= 1.85);

    $apresMem = $solde($joueurMem);
    // Gain entre 0 et 37 (×1,85) → solde entre 980 et 1017.
    $test->assert('memory : solde cohérent', $apresMem >= 980.0 && $apresMem <= 1017.0);

    // --- Bingo ----------------------------------------------------------------
    $joueurBingo = $creer(1000.0);
    $resultat = $games->play($joueurBingo, GameCatalog::BINGO);

    $test->assert('bingo : partie jouée', $resultat['ok']);
    $test->same('bingo : coût de 20', 20, $resultat['cost']);
    $test->assert('bingo : carte 5×5', count($resultat['data']['card']) === 5 && count($resultat['data']['card'][0]) === 5);
    $test->assert('bingo : 30 numéros tirés', count($resultat['data']['drawn']) === 30);
    $test->assert('bingo : bingo_row -1 à 4', $resultat['data']['bingo_row'] >= -1 && $resultat['data']['bingo_row'] <= 4);

    $apresBingo = $solde($joueurBingo);
    // Perdu : 980. Gagné : 980 + 20×mult (30 à 200).
    $test->assert('bingo : solde cohérent', $apresBingo === 980.0 || ($apresBingo >= 1010.0 && $apresBingo <= 1180.0));

    // --- Coin Pusher ------------------------------------------------------------
    $joueurCp = $creer(1000.0);
    $resultat = $games->play($joueurCp, GameCatalog::COIN_PUSHER);

    $test->assert('coin pusher : partie jouée', $resultat['ok']);
    $test->same('coin pusher : coût de 15', 15, $resultat['cost']);
    $test->assert('coin pusher : coins_won présent', isset($resultat['data']['coins_won']));
    $test->assert('coin pusher : multiplier présent', $resultat['data']['multiplier'] >= 0);

    $apresCp = $solde($joueurCp);
    // Perdu : 985. Gagné : 985 + 15×mult (jusqu'à 15×18×0,3 = 81 → 1066).
    $test->assert('coin pusher : solde cohérent', $apresCp === 985.0 || $apresCp > 985.0);

    // --- Jackpot ------------------------------------------------------------------
    // Sauvegarder le pot pour le restaurer ensuite
    $potAvant = $settings->value('games.jackpot_pot');
    $connection->execute("UPDATE `settings` SET `value` = '500' WHERE `key` = 'games.jackpot_pot'");

    $joueurJack = $creer(1000.0);
    $resultat = $games->play($joueurJack, GameCatalog::JACKPOT);

    $test->assert('jackpot : partie jouée', $resultat['ok']);
    $test->same('jackpot : coût de 50', 50, $resultat['cost']);
    $test->assert('jackpot : contribution = 40 (80 %)', $resultat['data']['contribution'] === 40.0);

    $apresJack = $solde($joueurJack);
    // Gagné : 950 + pot (≥ 540). Perdu : 950.
    $test->assert('jackpot : solde cohérent', $apresJack === 950.0 || $apresJack >= 1490.0);

    // Le pot a augmenté de 40 ; gagné, il est vidé (la mise compte dans le
    // pot remporté). Attendre 40 faisait échouer le test à chaque gain, 2 %
    // du temps.
    $potApres = (float) $settings->value('games.jackpot_pot');
    $test->assert('jackpot : pot mis à jour', $potApres === 540.0 || $potApres === 0.0);

    // --- Battle ----------------------------------------------------------------------
    $joueurBattle = $creer(1000.0);
    $resultat = $games->play($joueurBattle, GameCatalog::BATTLE);

    $test->assert('battle : partie jouée', $resultat['ok']);
    $test->same('battle : coût de 30', 30, $resultat['cost']);
    $test->assert('battle : lancer joueur 1-100', $resultat['data']['player_roll'] >= 1 && $resultat['data']['player_roll'] <= 100);
    $test->assert('battle : lancer bot 1-100', $resultat['data']['bot_roll'] >= 1 && $resultat['data']['bot_roll'] <= 100);

    $apresBattle = $solde($joueurBattle);
    // Perdu : 970. Gagné : 970 + 57 = 1027.
    $test->assert('battle : solde cohérent', $apresBattle === 970.0 || $apresBattle === 1027.0);

    // --- Tournament --------------------------------------------------------------------
    $joueurTourn = $creer(1000.0);
    $resultat = $games->play($joueurTourn, GameCatalog::TOURNAMENT);

    $test->assert('tournament : partie jouée', $resultat['ok']);
    $test->same('tournament : coût de 100', 100, $resultat['cost']);
    $test->assert('tournament : 5 épreuves', count($resultat['data']['results']) === 5);
    $test->assert('tournament : score 0-5', $resultat['data']['score'] >= 0 && $resultat['data']['score'] <= 5);
    $test->assert('tournament : multiplicateur du barème', $resultat['data']['multiplier'] == GameService::TOURNAMENT_PAYOUTS[$resultat['data']['score']]);

    $apresTourn = $solde($joueurTourn);
    // Perdu (score < 2) : 900. Sinon 900 + 100 × barème.
    $test->assert('tournament : solde cohérent', $apresTourn === 900.0 || $apresTourn > 900.0);

    // --- Solde insuffisant ---------------------------------------------------
    $pauvre = $creer(5.0);
    $refus = $games->play($pauvre, GameCatalog::COINFLIP, 'pile');

    $test->assert('solde insuffisant : refusé', !$refus['ok']);
    $test->same('solde insuffisant : rien débité', 5.0, $solde($pauvre));

    // --- Compte restreint ----------------------------------------------------
    $restreint = $creer(100.0, 1);
    $refusRestreint = $games->play($restreint, GameCatalog::COINFLIP, 'pile');

    $test->assert('compte restreint : refusé', !$refusRestreint['ok']);
    $test->same('compte restreint : rien débité', 100.0, $solde($restreint));

    // --- Jeux désactivés -----------------------------------------------------
    $connection->execute("UPDATE `settings` SET `value` = '0' WHERE `key` = 'games.enabled'");
    $ferme = $creer(100.0);
    $refusFerme = $games->play($ferme, GameCatalog::COINFLIP, 'pile');

    $test->assert('jeux désactivés : refusé', !$refusFerme['ok']);
    $test->same('jeux désactivés : rien débité', 100.0, $solde($ferme));
    $connection->execute("UPDATE `settings` SET `value` = '1' WHERE `key` = 'games.enabled'");

    // --- Jeu inconnu ---------------------------------------------------------
    $inconnu = $creer(100.0);
    $refusInconnu = $games->play($inconnu, 'jeu_inexistant', '');

    $test->assert('jeu inconnu : refusé', !$refusInconnu['ok']);
    $test->same('jeu inconnu : rien débité', 100.0, $solde($inconnu));

    // --- Choix invalide ------------------------------------------------------
    $choixInvalide = $creer(100.0);
    $refusChoix = $games->play($choixInvalide, GameCatalog::COINFLIP, 'autre');

    $test->assert('choix invalide : refusé', !$refusChoix['ok']);
    $test->same('choix invalide : rien débité', 100.0, $solde($choixInvalide));

    // Dés : choix hors bornes (1 et 13)
    $refusDes1 = $games->play($choixInvalide, GameCatalog::DICE, '1');
    $test->assert('dés : 1 refusé', !$refusDes1['ok']);
    $refusDes13 = $games->play($choixInvalide, GameCatalog::DICE, '13');
    $test->assert('dés : 13 refusé', !$refusDes13['ok']);
    $test->same('dés : rien débité pour choix invalide', 100.0, $solde($choixInvalide));

    // --- House edge : sur la durée, les jeux consomment des points ----------
    // Un grand nombre de parties de pile ou face : le gain théorique est
    // 1,8× la mise avec 50% de chance, soit un RTP de 90 %. Sur 200 parties,
    // le joueur finissait gagnant environ une fois sur seize et le test
    // échouait sans bug ; sur 1 000, la perte moyenne (1 000 points) dépasse
    // trois écarts types et le hasard ne le fait plus mentir.
    $houseEdge = $creer(20000.0);
    $soldeAvant = $solde($houseEdge);

    for ($i = 0; $i < 1000; ++$i) {
        $games->play($houseEdge, GameCatalog::COINFLIP, $i % 2 === 0 ? 'pile' : 'face');
    }

    $soldeApres = $solde($houseEdge);
    $test->assert(
        'house edge : les jeux consomment des points sur la durée',
        $soldeApres < $soldeAvant,
    );

    // --- Nettoyage -----------------------------------------------------------
    foreach ($crees as $id) {
        $connection->execute('DELETE FROM `mines_games` WHERE `user_id` = :id', ['id' => $id]);
        $connection->execute('DELETE FROM `tower_games` WHERE `user_id` = :id', ['id' => $id]);
        $connection->execute('DELETE FROM `bonus_events` WHERE `user_id` = :id', ['id' => $id]);
        $connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $id]);
    }

    // Restaurer le pot jackpot
    if ($potAvant !== null) {
        $connection->execute(
            'UPDATE `settings` SET `value` = :v WHERE `key` = \'games.jackpot_pot\'',
            ['v' => $potAvant],
        );
    }

    foreach ($saved as $clef => $valeur) {
        if ($valeur === null) {
            continue;
        }

        $connection->execute(
            'UPDATE `settings` SET `value` = :v WHERE `key` = :k',
            ['k' => $clef, 'v' => $valeur],
        );
    }

    $test->assert('nettoyage des comptes de test', true);
};
