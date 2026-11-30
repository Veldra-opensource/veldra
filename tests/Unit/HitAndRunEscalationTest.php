<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Services\HitAndRunService;

/**
 * Escalade des Hit & Run : nombre d'infractions → sanction et restriction.
 */
return static function (TestRunner $test): void {
    $test->suite('Escalade des Hit & Run');

    $config = new Config(sys_get_temp_dir());
    $config->set('site.hr.sanctions.restriction_steps', [4 => 1, 5 => 2, 6 => 3]);

    // Seule la configuration sert à ces calculs : les autres dépendances
    // (base, tracker) ne sont pas construites.
    $service = (new ReflectionClass(HitAndRunService::class))->newInstanceWithoutConstructor();
    Closure::bind(fn () => $this->config = $config, $service, HitAndRunService::class)();

    $attendus = [0 => 0, 1 => 0, 3 => 0, 4 => 1, 5 => 2, 6 => 3, 16 => 3];

    foreach ($attendus as $infractions => $niveau) {
        $test->same(
            sprintf('%d infraction(s) → niveau %d', $infractions, $niveau),
            $niveau,
            $service->restrictionLevelForCount($infractions),
        );
    }

    $test->same('3e infraction : avertissement sévère', 3, $service->sanctionForInfractionCount(3));
    $test->same('4e infraction : restriction', 4, $service->sanctionForInfractionCount(4));
};
