<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Config;

/**
 * Génération des clés d'announce.
 *
 * Le passkey identifie l'utilisateur auprès du tracker (TRACKER_ENGINE.md).
 * Il doit être long, aléatoire et impossible à deviner.
 *
 * Contrairement au mot de passe, il n'est pas haché en Argon2id côté web : le
 * tracker doit le retrouver à chaque announce, ce qui exclut un hachage lent.
 * Le web le conserve donc en clair pour construire les fichiers .torrent, et
 * le tracker en gardera une empreinte rapide et indexable.
 */
final class PasskeyGenerator
{
    public function __construct(private readonly Config $config)
    {
    }

    public function generate(): string
    {
        $bytes = (int) $this->config->get('tracker.passkey.bytes', 32);

        // 32 octets → 64 caractères hexadécimaux, la longueur de la colonne.
        return bin2hex(random_bytes(max(16, $bytes)));
    }
}
