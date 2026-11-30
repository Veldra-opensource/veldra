<?php

declare(strict_types=1);

use AtlasTorrent\Services\RestrictionDecayService;

/**
 * Redescente des restrictions : chaque infraction est oubliée 14 jours après
 * son échéance, les plus récentes restent comptées.
 */
return static function (TestRunner $test): void {
    $test->suite('Redescente des restrictions');

    $jour = 86400;
    $fenetre = 14 * $jour;
    $paliers = [4 => 1, 5 => 2, 6 => 3];
    $maintenant = time();
    $ilYa = static fn (int $jours): int => $maintenant - $jours * $jour;

    // 6 infractions récentes (il y a 1 à 6 jours) : niveau 3.
    $six = array_map($ilYa, [1, 2, 3, 4, 5, 6]);
    $plan = RestrictionDecayService::plan($six, $paliers, 3, $fenetre);
    $test->same('niveau 3 : pas de redescente due', false, $plan['pending']);
    $test->same('niveau 3 : redescend au niveau 2', 2, $plan['next_level']);
    $test->same('niveau 3 : quand la 6e plus récente (6 j) est oubliée', $ilYa(6) + $fenetre, $plan['next_at']);
    $test->same('normal quand la 4e plus récente (4 j) est oubliée', $ilYa(4) + $fenetre, $plan['normal_at']);

    // Le cas évoqué : 6 anciennes déjà sorties de la fenêtre (non comptées),
    // 3 récentes de 5 jours. Elles ne sont pas effacées : il reste 3
    // infractions, sous le premier palier de restriction.
    $trois = array_map($ilYa, [5, 5, 5]);
    $plan = RestrictionDecayService::plan($trois, $paliers, 3, $fenetre);
    $test->same('3 récentes : une restriction de niveau 3 est due à la baisse', true, $plan['pending']);
    $test->same('3 récentes sur un compte non restreint : rien à faire', false, RestrictionDecayService::plan($trois, $paliers, 0, $fenetre)['pending']);

    // Plus aucune infraction comptée : retour à la normale dû.
    $test->same('aucune infraction récente : redescente due', true, RestrictionDecayService::plan([], $paliers, 1, $fenetre)['pending']);
};
