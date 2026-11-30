<?php

declare(strict_types=1);

use AtlasTorrent\Core\Cache\ArrayCache;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Core\Security\Csrf;
use AtlasTorrent\Core\Security\Hash;
use AtlasTorrent\Repositories\RecoveryCodeRepository;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\SupportRequestRepository;
use AtlasTorrent\Repositories\UserCredentialRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\AccountRecoveryService;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PasskeyGenerator;
use AtlasTorrent\Services\RecoveryCodeService;
use AtlasTorrent\Validators\RegistrationValidator;

/**
 * Récupération de compte sans email.
 *
 * Deux propriétés à tenir : une preuve fausse ne change jamais rien, et une
 * preuve valide referme derrière elle (sessions closes, code de récupération
 * consommé).
 */
return static function (TestRunner $test): void {
    $basePath = dirname(__DIR__, 2);

    Env::load($basePath . '/.env');
    $config = new Config($basePath . '/config');
    $config->load();

    // --- Solidité du code secret : indépendante de la base -------------------
    $test->suite('Solidité du code secret');

    // Paires plutôt que clés : une clé numérique devient un entier, et le
    // passer à un paramètre `string` en mode strict lève un TypeError au lieu
    // de la ValidationException qu'on veut observer.
    $faibles = [
        ['12345678', 'une suite croissante'],
        ['87654321', 'une suite décroissante'],
        ['00000000', 'un chiffre unique'],
        ['12121212', 'deux chiffres alternés'],
        ['19901990', 'un bloc répété'],
        ['1234', 'un code trop court'],
    ];

    foreach ($faibles as [$code, $libelle]) {
        $test->throws(
            $libelle . ' est refusé',
            ValidationException::class,
            static fn () => RegistrationValidator::assertSecretCodeStrength($code),
        );
    }

    foreach (['48207193', '30859823', '90218374'] as $solide) {
        RegistrationValidator::assertSecretCodeStrength($solide);
        $test->assert('« ' . $solide .' » est accepté', true);
    }

    $logger = new Logger($basePath . '/storage/logs', 'critical');
    $connection = new Connection((array) $config->get('database.connections.migration', []), $logger);

    try {
        $connection->scalar('SELECT 1');
    } catch (DatabaseException) {
        $test->suite('Récupération (ignoré — base injoignable)');

        return;
    }

    $test->suite('Récupération de compte');

    $hash = new Hash(['memory_cost' => 8192, 'time_cost' => 1, 'threads' => 1], new ArrayCache());
    $users = new UserRepository($connection);
    $credentials = new UserCredentialRepository($connection);
    $session = new InMemorySession();

    $recoveryCodes = new RecoveryCodeService(
        $connection,
        $hash,
        new RecoveryCodeRepository($connection),
        new SettingRepository($connection),
    );

    $auth = new AuthService(
        $users,
        $credentials,
        new RoleRepository($connection),
        $recoveryCodes,
        new PasskeyGenerator($config),
        $hash,
        $session,
        new Csrf($session),
        $connection,
        new SettingRepository($connection),
    );

    $recovery = new AccountRecoveryService(
        $connection,
        $users,
        $credentials,
        $recoveryCodes,
        $hash,
        new \AtlasTorrent\Core\Session\SessionFiles($basePath . '/storage/sessions'),
    );

    $nom = 'rec_' . bin2hex(random_bytes(4));
    $motDePasse = 'une-phrase-de-passe-solide';
    $codeSecret = '48207193';

    $codes = $auth->register($nom, $motDePasse, $codeSecret);
    $userId = (int) $users->findByUsername($nom)?->id;

    try {
        // --- Une preuve fausse ne change rien --------------------------------
        $test->throws(
            'un code secret faux est refusé',
            ForbiddenException::class,
            static fn () => $recovery->resetPasswordWithSecretCode($nom, '11223344', 'un-mot-de-passe-neuf'),
        );

        $test->throws(
            'un pseudo inconnu est refusé de la même façon',
            ForbiddenException::class,
            static fn () => $recovery->resetPasswordWithSecretCode('personne-ici', $codeSecret, 'un-mot-de-passe-neuf'),
        );

        $test->assert(
            'après un échec, l’ancien mot de passe fonctionne toujours',
            $auth->attempt($nom, $motDePasse, $codeSecret) !== null,
        );

        // --- Mot de passe réinitialisé par le code secret ----------------------
        $nouveau = 'mon-nouveau-mot-de-passe';
        $recovery->resetPasswordWithSecretCode($nom, $codeSecret, $nouveau);

        $test->same('l’ancien mot de passe ne fonctionne plus', null, $auth->attempt($nom, $motDePasse, $codeSecret));
        $test->assert('le nouveau fonctionne', $auth->attempt($nom, $nouveau, $codeSecret) !== null);

        // Un mot de passe faible est refusé, comme à l'inscription.
        $test->throws(
            'un nouveau mot de passe trop court est refusé',
            ForbiddenException::class,
            static fn () => $recovery->resetPasswordWithSecretCode($nom, $codeSecret, 'court'),
        );

        // --- Mot de passe réinitialisé par un code de récupération -------------
        $encore = 'encore-un-autre-mot-de-passe';
        $recovery->resetPasswordWithRecoveryCode($nom, $codes[0], $encore);

        $test->assert('le code de récupération ouvre le mot de passe', $auth->attempt($nom, $encore, $codeSecret) !== null);

        $test->throws(
            'le même code de récupération ne sert pas deux fois',
            ForbiddenException::class,
            static fn () => $recovery->resetPasswordWithRecoveryCode($nom, $codes[0], 'un-mot-de-passe-de-plus'),
        );

        // --- Code secret réinitialisé par le mot de passe ------------------------
        $test->throws(
            'un mot de passe faux ne change pas le code secret',
            ForbiddenException::class,
            static fn () => $recovery->resetSecretCode($nom, 'mauvais-mot-de-passe', '90218374'),
        );

        $test->throws(
            'un nouveau code secret devinable est refusé',
            ValidationException::class,
            static fn () => $recovery->resetSecretCode($nom, $encore, '12345678'),
        );

        $recovery->resetSecretCode($nom, $encore, '90218374');

        $test->same('l’ancien code secret ne fonctionne plus', null, $auth->attempt($nom, $encore, $codeSecret));
        $test->assert('le nouveau code secret fonctionne', $auth->attempt($nom, $encore, '90218374') !== null);

        // --- Les sessions sont fermées -------------------------------------------
        // Sur le stockage réel, c'est-à-dire des fichiers. Ce test insérait une
        // ligne dans une table `sessions` qu'aucune ligne de code n'alimente :
        // il vérifiait qu'un DELETE s'exécutait, pas qu'une session se fermait,
        // et il passait alors que la reprise de compte laissait l'ancienne
        // session parfaitement utilisable.
        $dossier = $basePath . '/storage/sessions';
        $fichier = $dossier . '/sess_test' . bin2hex(random_bytes(8));
        file_put_contents($fichier, sprintf('__user_id|i:%d;', $userId));

        // Une session appartenant à quelqu'un d'autre ne doit pas être emportée.
        $voisin = $dossier . '/sess_test' . bin2hex(random_bytes(8));
        file_put_contents($voisin, sprintf('__user_id|i:%d;', $userId + 999000));

        $recovery->resetPasswordWithSecretCode($nom, '90218374', 'dernier-mot-de-passe-choisi');

        $test->assert('la réinitialisation ferme la session du compte', !file_exists($fichier));
        $test->assert('les sessions des autres comptes survivent', file_exists($voisin));

        @unlink($voisin);

        // --- Demandes d'aide ------------------------------------------------------
        $requests = new SupportRequestRepository($connection);
        $id = $requests->open($nom, 'contact@exemple.invalid', 'début août', 'Je partage depuis un an.');

        $test->assert('la demande est en attente', $requests->openCount() >= 1);
        $test->same('le plafond par pseudo est compté', 1, $requests->recentForUsername($nom));

        $test->assert('la clôture réussit', $requests->close($id, $userId, 'handled'));
        $test->assert('une demande close ne se referme pas', !$requests->close($id, $userId, 'handled'));

        $test->same(
            'l’adresse de contact est effacée à la clôture',
            '',
            (string) $connection->scalar('SELECT `contact_email` FROM `support_requests` WHERE `id` = :id', ['id' => $id]),
        );
    } finally {
        $connection->execute('DELETE FROM `support_requests` WHERE `username` = :u', ['u' => $nom]);
        $connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $userId]);
    }
};
