<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Services\Staff\Console\ShellRunner;
use AtlasTorrent\Services\Staff\Console\TerminalService;

/**
 * Console du propriétaire : exécution bornée et cibles SSH filtrées.
 */
return static function (TestRunner $test): void {
    $test->suite('Console du propriétaire');

    $runner = new ShellRunner(sys_get_temp_dir(), 2);
    $config = new Config(sys_get_temp_dir() . '/config-inexistante');

    $ok = $runner->run(['/bin/sh', '-c', 'echo bonjour; exit 3']);
    $test->same('la sortie de la commande est rendue', "bonjour\n", $ok['output']);
    $test->same('le code de sortie est rendu', 3, $ok['exit']);

    $long = $runner->run(['/bin/sh', '-c', 'sleep 5; echo fini']);
    $test->assert('une commande trop longue est interrompue', $long['timed_out'] && $long['exit'] === null);
    $test->assert('l’interruption respecte le délai', $long['duration_ms'] < 4000);

    $bavard = $runner->run(['/bin/sh', '-c', 'head -c 400000 /dev/zero | tr "\0" a']);
    $test->assert('une sortie trop longue est tronquée', $bavard['truncated']
        && strlen($bavard['output']) === ShellRunner::MAX_OUTPUT_BYTES);

    $config->set('console.ssh_targets', 'tracker=deploy@tracker.internal:2222, local=root@x:22, pirate=-oProxyCommand=x@h:1, bad');
    $terminal = new TerminalService($config, $runner);
    $test->same(
        'seules les cibles SSH bien formées sont proposées',
        ['local', 'tracker'],
        array_keys($terminal->targets()),
    );

    $test->same('la cible locale exécute la commande', "ok\n", $terminal->run('local', 'echo ok')['output']);

    $refus = false;
    try {
        $terminal->run('inconnue', 'id');
    } catch (InvalidArgumentException) {
        $refus = true;
    }
    $test->assert('une cible inconnue est refusée', $refus);

    $sansCle = false;
    try {
        $terminal->run('tracker', 'id');
    } catch (InvalidArgumentException) {
        $sansCle = true;
    }
    $test->assert('SSH refusé sans clé ni known_hosts configurés', $sansCle);
};
