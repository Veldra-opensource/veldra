<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Range les paramètres du site par sujet.
 *
 * Le groupe « général » avait servi de fourre-tout : le nom du site y côtoyait
 * l'ouverture des inscriptions, le mode maintenance et un raccourci de barre
 * latérale. Trois sujets sans rapport dans un même bloc, et un écran où l'on ne
 * trouvait aucun réglage là où on le cherchait.
 *
 * Le freeleech quitte de même le groupe « torrent » : cinq réglages sur sept y
 * parlaient de freeleech, noyant les deux qui portent réellement sur la
 * publication.
 *
 * Seule la colonne `group` change — clés, valeurs et descriptions restent
 * intactes, et rien dans le code ne lit un paramètre par son groupe.
 */
return new class implements Migration {
    /**
     * Nouveau groupe, par clé.
     *
     * @var array<string, string>
     */
    private const GROUPES = [
        'site.name' => 'identite',
        'site.tagline' => 'identite',
        'site.games_link' => 'identite',

        'site.registration_open' => 'inscription',
        'site.invite_only' => 'inscription',
        'user.default_invites' => 'inscription',
        'user.recovery_codes_count' => 'inscription',

        'site.maintenance' => 'maintenance',
        'site.maintenance_tracker' => 'maintenance',

        'torrent.freeleech_global' => 'freeleech',
        'torrent.freeleech_reason' => 'freeleech',
        'torrent.freeleech_until' => 'freeleech',
        'torrent.freeleech_weekly' => 'freeleech',
        'torrent.freeleech_weekday' => 'freeleech',
    ];

    public function description(): string
    {
        return 'Paramètres du site regroupés par sujet';
    }

    public function up(Connection $connection): void
    {
        foreach (self::GROUPES as $clef => $groupe) {
            $connection->execute(
                'UPDATE `settings` SET `group` = :groupe WHERE `key` = :clef',
                ['groupe' => $groupe, 'clef' => $clef],
            );
        }
    }

    public function down(Connection $connection): void
    {
        foreach (array_keys(self::GROUPES) as $clef) {
            $connection->execute(
                'UPDATE `settings` SET `group` = :groupe WHERE `key` = :clef',
                [
                    'groupe' => str_starts_with($clef, 'torrent.') ? 'torrent'
                        : (str_starts_with($clef, 'user.') ? 'user' : 'general'),
                    'clef' => $clef,
                ],
            );
        }
    }
};
