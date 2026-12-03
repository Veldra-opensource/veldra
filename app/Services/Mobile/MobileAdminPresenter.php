<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Mobile;

/**
 * Sortie JSON des écrans d'administration mobiles.
 *
 * Les services d'administration renvoient des tableaux pensés pour les vues
 * du site. On les transmet à l'application tels que le staff les voit déjà,
 * mais on retire par principe toute clé qui pourrait porter un secret : une
 * colonne ajoutée plus tard à une requête ne doit pas fuiter par l'API.
 */
final class MobileAdminPresenter
{
    /** Motif des clés jamais transmises, quelle que soit leur profondeur. */
    private const SECRET_KEYS = '/(hash|passkey|password|secret|token|cipher|api_?key|salt|ip(_|$)|address)/i';

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public function clean(array $data, int $depth = 0): array
    {
        if ($depth > 8) {
            return [];
        }

        $propre = [];

        foreach ($data as $cle => $valeur) {
            if (is_string($cle) && preg_match(self::SECRET_KEYS, $cle) === 1) {
                continue;
            }

            // Modèles (User…) : seules leurs propriétés publiques.
            if (is_object($valeur)) {
                $valeur = get_object_vars($valeur);
            }

            if (is_array($valeur)) {
                $propre[$cle] = $this->clean($valeur, $depth + 1);
            } elseif (is_scalar($valeur) || $valeur === null) {
                $propre[$cle] = $valeur;
            }
        }

        return $propre;
    }
}
