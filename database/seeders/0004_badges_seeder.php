<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;

/**
 * Catalogue des badges.
 *
 * Chaque badge décrit un critère mesurable et le palier qui le déclenche ;
 * `BadgeService` ne fait que comparer. Ajouter une ligne ici suffit — aucun
 * code à écrire, tant que le critère existe déjà.
 *
 * Trois principes ont guidé la liste :
 *
 * - **des paliers échelonnés** plutôt qu'un seuil unique. Un badge hors
 *   d'atteinte ne motive personne ; une série qui commence bas donne une
 *   première victoire tôt, puis de quoi viser plus haut ;
 * - **récompenser ce qui sert la communauté**, pas seulement ce qui se compte.
 *   Le seed, la publication, les réponses utiles et le parrainage rapportent
 *   davantage que le simple fait d'être présent ;
 * - **des primes croissantes**, parce que l'effort l'est aussi. Elles restent
 *   modestes devant les gains de seed : un badge marque une étape, il ne
 *   remplace pas le partage.
 *
 * Les primes sont versées une fois pour toutes à l'obtention, et le registre
 * des points interdit structurellement de les verser deux fois.
 */
return static function (Connection $connection): int {
    $badges = [
        // slug, nom, description, icône, couleur, critère, palier, prime, position

        // --- Ancienneté ------------------------------------------------------
        ['newcomer', 'Bienvenue', 'A rejoint la communauté.', 'star', '#8b949e', 'seniority_days', 0, 10, 100],
        ['settled', 'Installé', 'Un mois de présence.', 'clock', '#8b949e', 'seniority_days', 30, 25, 110],
        ['regular', 'Habitué', 'Six mois de présence.', 'clock', '#58a6ff', 'seniority_days', 180, 75, 120],
        ['veteran', 'Vétéran', 'Un an de présence.', 'clock', '#d2a8ff', 'seniority_days', 365, 200, 130],
        ['ancient', 'Pilier', 'Trois ans de présence.', 'crown', '#ffd700', 'seniority_days', 1095, 750, 140],

        // --- Partage : temps de seed -----------------------------------------
        ['seeder_first', 'Premier partage', '24 heures de seed cumulées.', 'share', '#8b949e', 'seedtime_hours', 24, 25, 210],
        ['seeder_week', 'Graine tenace', '168 heures de seed, soit une semaine.', 'share', '#58a6ff', 'seedtime_hours', 168, 75, 220],
        ['seeder_month', 'Semeur', '720 heures de seed, soit un mois.', 'share', '#3fb950', 'seedtime_hours', 720, 200, 230],
        ['seed_master', 'Seed Master', '1 000 heures de seed.', 'share', '#00d2b8', 'seedtime_hours', 1000, 300, 240],
        ['seed_legend', 'Gardien du catalogue', '5 000 heures de seed.', 'crown', '#ffd700', 'seedtime_hours', 5000, 1200, 250],

        // --- Partage : volume envoyé -----------------------------------------
        ['upload_10', 'Premiers octets', '10 Go envoyés.', 'upload', '#8b949e', 'upload_gb', 10, 25, 310],
        ['upload_100', 'Bon donneur', '100 Go envoyés.', 'upload', '#58a6ff', 'upload_gb', 100, 75, 320],
        ['upload_1000', 'Généreux', '1 To envoyé.', 'upload', '#3fb950', 'upload_gb', 1000, 300, 330],
        ['upload_10000', 'Colonne vertébrale', '10 To envoyés.', 'crown', '#ffd700', 'upload_gb', 10000, 1500, 340],

        // --- Ratio ------------------------------------------------------------
        ['ratio_1', 'À l’équilibre', 'Ratio de 1,0 atteint.', 'trophy', '#8b949e', 'ratio_percent', 100, 50, 410],
        ['ratio_2', 'Deux fois plus', 'Ratio de 2,0 atteint.', 'trophy', '#3fb950', 'ratio_percent', 200, 150, 420],
        ['ratio_5', 'Sans commune mesure', 'Ratio de 5,0 atteint.', 'trophy', '#ffd700', 'ratio_percent', 500, 500, 430],

        // --- Publication -------------------------------------------------------
        ['uploader_first', 'Première publication', 'Un torrent publié.', 'torrent', '#8b949e', 'torrents_published', 1, 50, 510],
        ['uploader_10', 'Pourvoyeur', 'Dix torrents publiés.', 'torrent', '#58a6ff', 'torrents_published', 10, 150, 520],
        ['uploader_50', 'Bibliothécaire', 'Cinquante torrents publiés.', 'torrent', '#3fb950', 'torrents_published', 50, 500, 530],
        ['uploader_200', 'Archiviste', 'Deux cents torrents publiés.', 'crown', '#ffd700', 'torrents_published', 200, 1500, 540],
        ['catalog_100gb', 'Poids lourd', '100 Go apportés au catalogue.', 'upload', '#58a6ff', 'published_gb', 100, 150, 550],
        ['catalog_1tb', 'Fonds de commerce', '1 To apporté au catalogue.', 'upload', '#ffd700', 'published_gb', 1000, 800, 560],
        ['popular_100', 'Ça plaît', 'Vos torrents ont été téléchargés 100 fois.', 'download', '#3fb950', 'downloads_received', 100, 200, 570],
        ['popular_1000', 'Incontournable', 'Vos torrents ont été téléchargés 1 000 fois.', 'crown', '#ffd700', 'downloads_received', 1000, 1000, 580],

        // --- Forum -------------------------------------------------------------
        ['first_post', 'Première prise de parole', 'Un message publié.', 'forum', '#8b949e', 'forum_posts', 1, 10, 610],
        ['talkative', 'Bavard', 'Cinquante messages publiés.', 'forum', '#58a6ff', 'forum_posts', 50, 75, 620],
        ['chatterbox', 'Voix de la communauté', 'Cinq cents messages publiés.', 'megaphone', '#3fb950', 'forum_posts', 500, 400, 630],
        ['topic_starter', 'Lanceur de sujets', 'Dix sujets ouverts.', 'pencil', '#58a6ff', 'forum_topics', 10, 75, 640],
        ['solver', 'Dépanneur', 'Une réponse retenue comme solution.', 'check', '#3fb950', 'forum_solutions', 1, 50, 650],
        ['solver_10', 'Sauveur', 'Dix réponses retenues comme solutions.', 'double-check', '#ffd700', 'forum_solutions', 10, 400, 660],
        ['appreciated', 'Apprécié', 'Cinquante réactions reçues.', 'thumbs-up', '#d2a8ff', 'reactions_received', 50, 150, 670],

        // --- Réputation ---------------------------------------------------------
        ['helpful', 'Serviable', 'Cinquante points de réputation.', 'trophy', '#3fb950', 'reputation', 50, 75, 710],
        ['community_star', 'Étoile de la communauté', 'Deux cent cinquante points de réputation.', 'star', '#ffd700', 'reputation', 250, 400, 720],
        ['community_pillar', 'Référence', 'Mille points de réputation.', 'crown', '#ffd700', 'reputation', 1000, 1200, 730],

        // --- Vie du site ---------------------------------------------------------
        ['commenter', 'Donneur d’avis', 'Dix commentaires sous des torrents.', 'quote', '#8b949e', 'torrent_comments', 10, 50, 810],
        ['commenter_100', 'Critique', 'Cent commentaires sous des torrents.', 'quote', '#58a6ff', 'torrent_comments', 100, 250, 820],
        ['curator', 'Collectionneur', 'Cinquante torrents en favori.', 'star', '#d2a8ff', 'favorites', 50, 75, 830],
        ['sponsor', 'Parrain', 'Une invitation utilisée.', 'user-plus', '#3fb950', 'invites_used', 1, 100, 840],
        ['sponsor_5', 'Recruteur', 'Cinq invitations utilisées.', 'users', '#ffd700', 'invites_used', 5, 400, 850],
        ['honest', 'Parole tenue', 'Dix obligations de seed honorées.', 'shield', '#3fb950', 'hit_and_runs_cleared', 10, 200, 860],

        // --- Progression ----------------------------------------------------------
        ['level_5', 'Niveau 5', 'Cinquième niveau atteint.', 'sparkle', '#58a6ff', 'level', 5, 100, 910],
        ['level_10', 'Niveau 10', 'Dixième niveau atteint.', 'sparkle', '#3fb950', 'level', 10, 300, 920],
        ['level_25', 'Niveau 25', 'Vingt-cinquième niveau atteint.', 'crown', '#ffd700', 'level', 25, 1000, 930],
        ['saver', 'Épargnant', 'Dix mille points bonus gagnés.', 'coins', '#ffd700', 'bonus_earned', 10000, 500, 940],
    ];

    foreach ($badges as [$slug, $name, $description, $icon, $color, $rule, $threshold, $reward, $position]) {
        $connection->execute(
            'INSERT INTO `badges`
                (`slug`, `name`, `description`, `icon`, `color`, `rule`, `threshold`, `reward_points`, `position`)
             VALUES (:slug, :name, :description, :icon, :color, :rule, :threshold, :reward, :position)
             ON DUPLICATE KEY UPDATE
                `name` = VALUES(`name`),
                `description` = VALUES(`description`),
                `icon` = VALUES(`icon`),
                `color` = VALUES(`color`),
                `rule` = VALUES(`rule`),
                `threshold` = VALUES(`threshold`),
                `reward_points` = VALUES(`reward_points`),
                `position` = VALUES(`position`)',
            compact('slug', 'name', 'description', 'icon', 'color', 'rule', 'threshold', 'reward', 'position'),
        );
    }

    return count($badges);
};
