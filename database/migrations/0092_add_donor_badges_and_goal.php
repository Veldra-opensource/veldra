<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Badges de donateur et objectif de financement.
 *
 * Les badges portent `rule = NULL` : contrairement aux 45 autres, aucun
 * critère automatique ne les décerne. Ils sont attribués par
 * `DonationRewardService` selon le cumul des dons validés du membre — le
 * badge suit l'argent réellement reçu, jamais une intention de don.
 *
 * Les paliers et l'objectif vivent dans `settings` plutôt que dans `config/` :
 * un site qui change de tarif ou d'objectif mensuel ne doit pas redéployer.
 * La règle d'ANTI_ABUSE.md tient toujours — ces badges sont cosmétiques, ils
 * n'accordent aucun droit et ne protègent d'aucune sanction.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Badges de donateur (paliers) et objectif de financement';
    }

    public function up(Connection $connection): void
    {
        $badges = [
            // slug, nom, description, icône, couleur, prime, position
            ['donor_bronze', 'Donateur', 'A soutenu le site par un don.', 'gift', '#cd7f32', 0, 900],
            ['donor_silver', 'Donateur confirmé', 'A soutenu le site de façon répétée.', 'gift', '#c0c0c0', 0, 910],
            ['donor_gold', 'Grand donateur', 'Soutient le site de longue date.', 'crown', '#ffd700', 0, 920],
        ];

        foreach ($badges as [$slug, $name, $description, $icon, $color, $reward, $position]) {
            $connection->execute(
                'INSERT INTO `badges` (`slug`, `name`, `description`, `icon`, `color`, `rule`, `threshold`, `reward_points`, `position`)
                 VALUES (:slug, :name, :description, :icon, :color, NULL, 0, :reward, :position)
                 ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`)',
                [
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'icon' => $icon,
                    'color' => $color,
                    'reward' => $reward,
                    'position' => $position,
                ],
            );
        }

        $settings = [
            // Paliers de cumul, en centimes : un membre atteint le palier dès
            // que la somme de ses dons validés le franchit.
            ['donation.tier_bronze_cents', '500', 'integer', 'donation', 1, 'Cumul de dons (centimes) pour le badge Donateur'],
            ['donation.tier_silver_cents', '2500', 'integer', 'donation', 1, 'Cumul de dons (centimes) pour le badge Donateur confirmé'],
            ['donation.tier_gold_cents', '10000', 'integer', 'donation', 1, 'Cumul de dons (centimes) pour le badge Grand donateur'],

            // Objectif de financement affiché sur la page Donation. Le montant
            // atteint est recalculé à la lecture depuis les dons validés du
            // mois : aucun compteur à tenir à jour, donc rien à désynchroniser.
            ['donation.goal_enabled', '0', 'boolean', 'donation', 1, 'Afficher un objectif de financement mensuel'],
            ['donation.goal_target_cents', '50000', 'integer', 'donation', 1, 'Objectif mensuel à atteindre (centimes)'],
            ['donation.goal_label', 'Frais de serveur du mois', 'string', 'donation', 1, 'Intitulé de l\'objectif de financement'],
        ];

        foreach ($settings as [$key, $value, $type, $group, $public, $description]) {
            $connection->execute(
                'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
                 VALUES (:key, :value, :type, :group, :public, :description)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
                [
                    'key' => $key,
                    'value' => $value,
                    'type' => $type,
                    'group' => $group,
                    'public' => $public,
                    'description' => $description,
                ],
            );
        }
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            "DELETE FROM `badges` WHERE `slug` IN ('donor_bronze', 'donor_silver', 'donor_gold')",
        );
        $connection->execute(
            "DELETE FROM `settings` WHERE `key` IN (
                'donation.tier_bronze_cents', 'donation.tier_silver_cents', 'donation.tier_gold_cents',
                'donation.goal_enabled', 'donation.goal_target_cents', 'donation.goal_label'
            )",
        );
    }
};
