<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;

/**
 * Permissions atomiques et leur attribution aux rôles.
 *
 * Une permission décrit une action précise, jamais un rôle : « peut modérer le
 * forum » se compose de plusieurs permissions, ce qui permet de créer un rôle
 * sur mesure sans toucher au code.
 *
 * Le Propriétaire reçoit l'intégralité des permissions déclarées, énumérées
 * depuis `$modules`. Ce commentaire affirmait auparavant qu'il les détenait
 * « par nature » — mais rien dans le code ne le prévoyait : sur une base
 * neuve, il n'en avait aucune.
 */
return static function (Connection $connection): int {
    /** @var array<string, array<string, string>> $modules */
    $modules = [
        'torrent' => [
            'torrent.view' => 'Consulter les torrents',
            'torrent.download' => 'Télécharger des torrents',
            'torrent.upload' => 'Publier un torrent',
            'torrent.publish_direct' => 'Publier sans passer par la validation',
            'torrent.edit_own' => 'Modifier ses propres torrents',
            'torrent.edit_any' => 'Modifier n\'importe quel torrent',
            'torrent.delete' => 'Supprimer un torrent',
            'torrent.validate' => 'Valider un torrent en attente',
            'torrent.comment' => 'Commenter un torrent',
            'torrent.freeleech' => 'Activer le freeleech',
        ],
        'forum' => [
            'forum.view' => 'Consulter le forum',
            'forum.create_topic' => 'Créer un sujet',
            'forum.reply' => 'Répondre à un sujet',
            'forum.edit_own' => 'Modifier ses propres messages',
            'forum.edit_any' => 'Modifier n\'importe quel message',
            'forum.delete' => 'Supprimer un message',
            'forum.moderate' => 'Déplacer, fermer et épingler les sujets',
        ],
        'message' => [
            'message.send' => 'Envoyer des messages privés',
            'message.attach' => 'Joindre un fichier à un message',
        ],
        'team' => [
            'team.view' => 'Consulter les teams',
            'team.manage' => 'Créer et gérer les teams',
        ],
        'user' => [
            'user.view_profile' => 'Consulter les profils',
            'user.edit_own' => 'Modifier son propre profil',
            'user.invite' => 'Envoyer des invitations',
            'user.restrict' => 'Appliquer une restriction à un compte',
            'user.manage_roles' => 'Attribuer ou retirer des rôles',
        ],
        'moderation' => [
            'moderation.view_reports' => 'Consulter les signalements',
            'moderation.handle_reports' => 'Traiter les signalements',
            'moderation.warn' => 'Émettre un avertissement',
            'moderation.notes' => 'Lire et écrire les notes internes du staff',
            'moderation.goals' => 'Gérer les objectifs du tableau de bord',
            'moderation.events' => 'Gérer les événements et concours',
            'staff.chat' => 'Utiliser le chat interne du staff',
        ],
        'admin' => [
            'admin.access' => 'Accéder à l\'administration',
            'admin.settings' => 'Modifier les paramètres du site',
            'admin.roles' => 'Gérer les rôles et permissions',
            'admin.announcements' => 'Publier des annonces',
            'admin.statistics' => 'Consulter les statistiques globales',
            'admin.maintenance' => 'Accéder aux outils de maintenance',
            'admin.catalog' => 'Gérer le catalogue (catégories, attributs, badges)',
        ],
    ];

    $count = 0;

    foreach ($modules as $module => $permissions) {
        foreach ($permissions as $name => $description) {
            $connection->execute(
                'INSERT INTO `permissions` (`name`, `description`, `module`)
                 VALUES (:name, :description, :module)
                 ON DUPLICATE KEY UPDATE
                    `description` = VALUES(`description`),
                    `module` = VALUES(`module`)',
                ['name' => $name, 'description' => $description, 'module' => $module],
            );

            ++$count;
        }
    }

    // Attribution par rôle. Chaque rôle est décrit par ce qu'il ajoute au
    // précédent, ce qui garde la hiérarchie lisible.
    $base = ['torrent.view', 'torrent.download', 'forum.view', 'user.view_profile', 'user.edit_own', 'team.view'];

    $newcomer = [...$base, 'forum.reply', 'message.send', 'message.attach'];
    // La publication est ouverte dès « Membre ». Ce qu'on gagne en montant en
    // rôle, ce n'est pas le droit de publier, c'est celui de publier sans
    // attendre : `torrent.publish_direct` court-circuite la file de validation.
    $member = [...$newcomer, 'forum.create_topic', 'forum.edit_own', 'torrent.comment',
        'message.attach', 'torrent.upload', 'torrent.edit_own'];
    $confirmed = [...$member];
    $powerUser = [...$confirmed, 'user.invite'];
    $uploader = [...$powerUser, 'torrent.publish_direct'];

    // Pas de `torrent.validate` ici : relire les publications d'autrui est un
    // acte de modération, et l'accorder ouvrait à ce rôle tout le tableau de
    // bord de modération. Publier beaucoup ne donne pas autorité sur ce que
    // publient les autres.
    $superUploader = [...$uploader];

    // Les rôles du staff partent de `$powerUser` et non de `$member` : bâtis
    // sur `$member`, ils perdaient tout ce qu'un membre gagne en montant —
    // concrètement `user.invite`, si bien qu'un Administrateur ne pouvait pas
    // inviter là où un Power User le pouvait. Un rôle supérieur ne doit jamais
    // en savoir moins qu'un rôle inférieur.
    $forumModerator = [...$powerUser, 'forum.edit_any', 'forum.delete', 'forum.moderate',
        'moderation.view_reports', 'moderation.handle_reports', 'moderation.warn', 'moderation.notes',
        'staff.chat'];

    $torrentModerator = [...$powerUser, 'torrent.edit_any', 'torrent.delete', 'torrent.validate',
        'torrent.publish_direct',
        'moderation.view_reports', 'moderation.handle_reports', 'moderation.warn', 'moderation.notes',
        'staff.chat'];

    $globalModerator = array_unique([...$forumModerator, ...$torrentModerator, 'user.restrict', 'team.manage',
        'moderation.goals', 'moderation.events']);

    $administrator = array_unique([...$globalModerator, 'torrent.freeleech',
        'user.manage_roles', 'admin.access', 'admin.settings', 'admin.roles', 'admin.announcements',
        'admin.statistics', 'admin.catalog']);

    // Le propriétaire détient tout ce qui est déclaré, par construction.
    //
    // Le rôle n'apparaissait nulle part dans ce tableau : sur une base neuve,
    // le compte le plus élevé du site se retrouvait avec zéro permission et ne
    // pouvait même pas ouvrir l'administration. Le défaut restait invisible en
    // développement, où les droits avaient été posés à la main une fois pour
    // toutes ; il ne se manifestait qu'au premier déploiement.
    //
    // Énuméré depuis `$modules` plutôt que recopié : une permission ajoutée
    // plus haut revient au propriétaire sans que personne ait à y penser.
    $owner = [];

    foreach ($modules as $permissions) {
        foreach (array_keys($permissions) as $name) {
            $owner[] = $name;
        }
    }

    $assignments = [
        'visitor' => ['torrent.view', 'forum.view'],
        'newcomer' => $newcomer,
        'member' => $member,
        'confirmed' => $confirmed,
        'power_user' => $powerUser,
        'uploader' => $uploader,
        'super_uploader' => $superUploader,
        'animator' => [...$powerUser, 'admin.announcements', 'team.manage', 'staff.chat'],
        'support' => [...$powerUser, 'moderation.view_reports', 'moderation.handle_reports', 'moderation.notes', 'staff.chat'],
        'forum_moderator' => $forumModerator,
        'torrent_moderator' => $torrentModerator,
        'global_moderator' => $globalModerator,
        'developer' => [...$base, 'admin.access', 'admin.maintenance'],
        'administrator' => $administrator,
        'head_administrator' => array_unique([...$administrator, 'admin.maintenance']),
        'owner' => $owner,

        // Rôles spéciaux : ils se cumulent au rôle principal, mais peuvent aussi
        // en tenir lieu. Vides, ils retiraient tout — jusqu'au téléchargement —
        // au membre qui les recevait comme rôle principal. Ils portent donc les
        // droits d'un membre, sans avantage de plus (DATABASE.md).
        'vip' => $member,
        'donator' => $member,

        // Restrictions : le forum et le profil restent accessibles au niveau
        // « suspendu » ; le niveau « limité » ne conserve que le profil, les
        // torrents devenant invisibles (ANTI_ABUSE.md).
        'suspended' => ['forum.view', 'user.view_profile', 'user.edit_own'],
        'restricted' => ['user.view_profile', 'user.edit_own'],
    ];

    foreach ($assignments as $role => $permissions) {
        // Retrait de ce qui n'est plus déclaré, avant l'ajout.
        //
        // Sans cette étape, le seeder n'était qu'additif : une permission
        // retirée du tableau restait accordée en base à jamais, et le code
        // cessait silencieusement de décrire la réalité. C'est ainsi que
        // « torrent.validate » est resté attaché à Super Uploader après avoir
        // été retiré d'ici.
        // Un rôle réglé depuis l'administration ne suit plus le code : la
        // décision prise à l'écran doit survivre au prochain `--seed`, sinon
        // l'écran ne servirait à rien.
        $surMesure = (int) $connection->scalar(
            'SELECT `permissions_customised` FROM `roles` WHERE `name` = :role',
            ['role' => $role],
        ) === 1;

        if ($surMesure) {
            continue;
        }

        $garde = [];
        $conserve = ['role' => $role];

        foreach (array_values($permissions) as $index => $permission) {
            $garde[] = ":k{$index}";
            $conserve["k{$index}"] = $permission;
        }

        $connection->execute(
            'DELETE rp FROM `role_permissions` rp
             JOIN `roles` r ON r.`id` = rp.`role_id`
             JOIN `permissions` p ON p.`id` = rp.`permission_id`
             WHERE r.`name` = :role'
            . ($garde === [] ? '' : ' AND p.`name` NOT IN (' . implode(', ', $garde) . ')'),
            $conserve,
        );

        if ($permissions === []) {
            continue;
        }

        $placeholders = [];
        $bindings = ['role' => $role];

        foreach (array_values($permissions) as $index => $permission) {
            $placeholders[] = ":p{$index}";
            $bindings["p{$index}"] = $permission;
        }

        $connection->execute(
            'INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
             SELECT r.`id`, p.`id`
             FROM `roles` r
             JOIN `permissions` p ON p.`name` IN (' . implode(', ', $placeholders) . ')
             WHERE r.`name` = :role',
            $bindings,
        );
    }

    return $count;
};
