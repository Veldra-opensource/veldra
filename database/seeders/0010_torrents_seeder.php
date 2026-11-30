<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Forum\ForumRenderer;

/**
 * Torrents de démonstration.
 *
 * Idempotent : chaque torrent porte un info_hash déterministe (SHA-1 du
 * titre), qui sert de clé stable. Les fichiers, tags, captures et commentaires
 * sont reconstruits à chaque passage. Les captures sont générées en WebP
 * (GD) avec un nom déterministe : re-seeder ne crée pas de doublon sur disque.
 */
if (!function_exists('generateScreenshot')) {
    /**
     * @return array{int, int}
     */
    function generateScreenshot(string $path, string $title, int $variant): array
    {
        if (is_file($path)) {
            $size = @getimagesize($path);

            return $size !== false ? [$size[0], $size[1]] : [1280, 720];
        }

        $width = 1280;
        $height = 720;

        $image = imagecreatetruecolor($width, $height);

        $seed = crc32($title . $variant);
        $hue = $seed % 360;
        [$r1, $g1, $b1] = hslToRgb(($hue + 10) % 360, 70, 42);
        [$r2, $g2, $b2] = hslToRgb($hue, 80, 18);

        for ($y = 0; $y < $height; ++$y) {
            $ratio = $y / max(1, $height - 1);
            $color = imagecolorallocate(
                $image,
                (int) round($r1 + ($r2 - $r1) * $ratio),
                (int) round($g1 + ($g2 - $g1) * $ratio),
                (int) round($b1 + ($b2 - $b1) * $ratio),
            );
            imageline($image, 0, $y, $width, $y, $color);
        }

        // Silhouettes de « contenu » : quelques blocs et lignes en basse luminosité.
        for ($i = 0; $i < 8; ++$i) {
            $x = ($seed * ($i + 3)) % max(1, $width - 160);
            $y = ($seed * ($i + 5) * 7) % max(1, $height - 120);
            imagefilledrectangle(
                $image,
                (int) $x,
                (int) $y,
                (int) $x + 60 + ($i * 20) % 220,
                (int) $y + 40 + ($i * 11) % 160,
                imagecolorallocate($image, 20 + ($i * 9) % 40, 22 + ($i * 6) % 30, 26),
            );
        }

        imagewebp($image, $path, 72);
        imagedestroy($image);

        return [$width, $height];
    }
}

if (!function_exists('hslToRgb')) {
    /**
     * @return array{int, int, int}
     */
    function hslToRgb(int $h, int $s, int $l): array
    {
        $c = (1 - abs(2 * $l / 100 - 1)) * $s / 100;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l / 100 - $c / 2;

        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0.0],
            $h < 120 => [$x, $c, 0.0],
            $h < 180 => [0.0, $c, $x],
            $h < 240 => [0.0, $x, $c],
            $h < 300 => [$x, 0.0, $c],
            default => [$c, 0.0, $x],
        };

        return [
            (int) round(($r + $m) * 255),
            (int) round(($g + $m) * 255),
            (int) round(($b + $m) * 255),
        ];
    }
}

if (!function_exists('slugify')) {
    /**
     * Slug simple (pas de dépendance externe dans les seeders).
     */
    function slugify(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? $value;

        return trim((string) $value, '-');
    }
}


return static function (Connection $connection): int {
    // Données et comptes de démonstration : jamais en production.
    if (Env::get('APP_ENV', 'production') === 'production') {
        return 0;
    }

    $uploader = $connection->scalar('SELECT `id` FROM `users` ORDER BY `id` LIMIT 1');

    if ($uploader === null) {
        return 0;
    }

    $uploader = (int) $uploader;
    $renderer = new ForumRenderer(new UserRepository($connection));

    /** @var list<array{
     *     title: string, category: string, tags: list<string>,
     *     description: string, days_ago: int, seeders: int, leechers: int,
     *     completed: int, freeleech: bool, screenshots: int,
     *     files: list<array{path: string, size: int}>,
     *     comments: list<array{content: string, days_ago: int}>
     * }> $torrents
     */
    $torrents = [
        [
            'title' => 'Dune — Deuxième partie (2024) 1080p BLURAY VFF',
            'category' => 'films',
            'attributes' => ['resolution:1080p', 'source:bluray', 'codec-video:x264-h-264', 'langue-audio:vff-france', 'genre:science-fiction'],
            'tags' => ['1080p', 'VFF', 'BluRay'],
            'description' => "L'épopée de Paul Atréides se poursuit.\n\n- Vidéo 1080p, encode x264\n- Piste VFF DTS-HD MA 5.1\n- Sous-titres français inclus\n\n**Qualité** : BluRay 2024, master restauré.",
            'days_ago' => 2,
            'seeders' => 42,
            'leechers' => 7,
            'completed' => 318,
            'freeleech' => false,
            'screenshots' => 3,
            'files' => [
                ['path' => 'dune-2024.mkv', 'size' => 15_200_000_000],
                ['path' => 'sous-titres/dune-2024.vff.srt', 'size' => 92_000],
                ['path' => 'sous-titres/dune-2024.vostfr.srt', 'size' => 88_000],
                ['path' => 'jaquette.webp', 'size' => 310_000],
            ],
            'comments' => [
                ['content' => 'Vidéo magnifique, merci pour le seed !', 'days_ago' => 1],
                ['content' => 'Le master restauré vaut vraiment le coup.', 'days_ago' => 0],
            ],
        ],
        [
            'title' => 'The Bear — Saison 3 4K WEB-DL VOSTFR',
            'category' => 'series',
            'attributes' => ['decoupage:saison-complete', 'resolution:4k-2160p', 'source:web-dl', 'langue-audio:vostfr', 'genre:drame'],
            'tags' => ['4K', 'VOSTFR', 'WEB-DL'],
            'description' => "La saison complète de la série saluée par la critique.\n\n- 10 épisodes en 4K HDR\n- VOSTFR, sous-titres forcés inclus",
            'days_ago' => 5,
            'seeders' => 17,
            'leechers' => 3,
            'completed' => 142,
            'freeleech' => false,
            'screenshots' => 2,
            'files' => [
                ['path' => 'the-bear-s03e01.mkv', 'size' => 5_400_000_000],
                ['path' => 'the-bear-s03e02.mkv', 'size' => 5_250_000_000],
                ['path' => 'the-bear-s03e03.mkv', 'size' => 5_600_000_000],
            ],
            'comments' => [
                ['content' => 'Bon ratio seedeurs/leechers, ça se télécharge vite.', 'days_ago' => 3],
            ],
        ],
        [
            'title' => 'Pink Floyd — The Dark Side of the Moon FLAC',
            'category' => 'musique',
            'attributes' => ['format:flac', 'qualite:lossless-16-bits', 'type-sortie:album', 'genre:rock'],
            'tags' => ['FLAC', 'Lossless', 'Rock'],
            'description' => "L'album mythique en perte de charge intégrale.\n\n- Rip vinyle remasterisé\n- Pochette et livret scannés en haute résolution",
            'days_ago' => 9,
            'seeders' => 64,
            'leechers' => 12,
            'completed' => 1_024,
            'freeleech' => true,
            'screenshots' => 1,
            'files' => [
                ['path' => '01 - Speak to Me.flac', 'size' => 18_000_000],
                ['path' => '02 - Breathe.flac', 'size' => 34_000_000],
                ['path' => '03 - On the Run.flac', 'size' => 46_000_000],
                ['path' => '04 - Time.flac', 'size' => 63_000_000],
                ['path' => '05 - The Great Gig in the Sky.flac', 'size' => 54_000_000],
                ['path' => '06 - Money.flac', 'size' => 58_000_000],
                ['path' => '07 - Us and Them.flac', 'size' => 71_000_000],
                ['path' => '08 - Any Colour You Like.flac', 'size' => 39_000_000],
                ['path' => '09 - Brain Damage.flac', 'size' => 41_000_000],
                ['path' => '10 - Eclipse.flac', 'size' => 22_000_000],
                ['path' => 'pochette/cover.webp', 'size' => 1_200_000],
            ],
            'comments' => [
                ['content' => 'FLAC de toute beauté, aucune coupure.', 'days_ago' => 7],
            ],
        ],
        [
            'title' => 'Baldur\'s Gate 3 — Édition Complète 2025',
            'category' => 'jeux-video',
            'attributes' => ['plateforme:pc-windows', 'contenu:jeu-complet', 'genre:rpg', 'langue:francais'],
            'tags' => ['PC', 'RPG', 'GOG'],
            'description' => "Le GOTY 2024 dans son édition complète.\n\n- Jeu + DLC + patch 8\n- Installation autonome, sans launcher\n- Archive partagée en 4 fichiers",
            'days_ago' => 12,
            'seeders' => 28,
            'leechers' => 9,
            'completed' => 486,
            'freeleech' => false,
            'screenshots' => 4,
            'files' => [
                ['path' => 'bg3.part1.rar', 'size' => 12_500_000_000],
                ['path' => 'bg3.part2.rar', 'size' => 12_500_000_000],
                ['path' => 'bg3.part3.rar', 'size' => 12_500_000_000],
                ['path' => 'bg3.part4.rar', 'size' => 6_200_000_000],
                ['path' => 'readme-fr.txt', 'size' => 4_000],
            ],
            'comments' => [
                ['content' => 'Attention à l\'espace disque, ça pèse lourd mais ça tourne nickel.', 'days_ago' => 6],
                ['content' => 'Le patch 8 change vraiment la fin du jeu.', 'days_ago' => 2],
            ],
        ],
        [
            'title' => 'Ubuntu Studio 24.04 LTS — AMD64',
            'category' => 'logiciels',
            'attributes' => ['systeme:linux', 'architecture:x64', 'usage:systeme-utilitaires', 'licence:libre-open-source'],
            'tags' => ['Linux', 'ISO', 'LTS'],
            'description' => "La distribution pour les créateurs.\n\n- ISO officielle x86-64\n- SHA-256 dans le fichier checksum\n- Conseillé : vérifier la somme avant gravure",
            'days_ago' => 20,
            'seeders' => 91,
            'leechers' => 5,
            'completed' => 2_150,
            'freeleech' => true,
            'screenshots' => 1,
            'files' => [
                ['path' => 'ubuntu-studio-24.04.iso', 'size' => 5_800_000_000],
                ['path' => 'SHA256SUMS', 'size' => 1_200],
                ['path' => 'SHA256SUMS.gpg', 'size' => 850],
            ],
            'comments' => [],
        ],
        [
            'title' => 'La Horde du Contrevent — Alain Damasio (EPUB)',
            'category' => 'livres-bd',
            'attributes' => ['format:epub', 'type:roman', 'langue:francais', 'genre:science-fiction'],
            'tags' => ['EPUB', 'Science-fiction', 'Français'],
            'description' => "Le classique de la SF francophone.\n\n- Format EPUB refondu, table des matières\n- Couverture intégrée\n- Version lisible sur tous les lecteurs",
            'days_ago' => 3,
            'seeders' => 33,
            'leechers' => 2,
            'completed' => 754,
            'freeleech' => false,
            'screenshots' => 0,
            'files' => [
                ['path' => 'la-horde-du-contrevent.epub', 'size' => 2_400_000],
            ],
            'comments' => [
                ['content' => 'Une claque. Si vous ne l\'avez pas lu, foncez.', 'days_ago' => 1],
            ],
        ],
        [
            'title' => 'Trompette, cuivres et jazz — Atelier de mixage',
            'category' => 'autres',
            'attributes' => [],
            'tags' => ['Atelier', 'Audio', 'Multipiste'],
            'description' => "Multipistes d'atelier pour s'entraîner au mixage.\n\n- 24 pistes .wav 48 kHz\n- Fiche de prise et consignes de mixage",
            'days_ago' => 30,
            'seeders' => 8,
            'leechers' => 4,
            'completed' => 96,
            'freeleech' => false,
            'exclusive' => true,
            'screenshots' => 1,
            'files' => [
                ['path' => 'multipistes/auditorium.wav', 'size' => 320_000_000],
                ['path' => 'multipistes/trompette.wav', 'size' => 96_000_000],
                ['path' => 'consignes.pdf', 'size' => 820_000],
            ],
            'comments' => [],
        ],
        [
            'title' => 'Les Bronzés — Le film 4K Remasterisé',
            'category' => 'films',
            'attributes' => ['resolution:1080p', 'source:bdrip', 'codec-video:x264-h-264', 'langue-audio:vff-france', 'genre:comedie'],
            'tags' => ['4K', 'VFF', 'Classique'],
            'description' => "Le film culte restauré en 4K.\n\n- HDR10, DTS-HD MA 5.1\n- Bonus : documentaire du tournage",
            'days_ago' => 15,
            'seeders' => 21,
            'leechers' => 6,
            'completed' => 289,
            'freeleech' => false,
            'exclusive' => true,
            'screenshots' => 3,
            'files' => [
                ['path' => 'les-bronzes-4k.mkv', 'size' => 22_000_000_000],
                ['path' => 'bonus/tournage.mkv', 'size' => 3_100_000_000],
                ['path' => 'jaquette.webp', 'size' => 290_000],
            ],
            'comments' => [],
        ],
        [
            'title' => 'Silly Symphonies — Compilation Walt Disney 1929-1939',
            'category' => 'films',
            'attributes' => ['resolution:1080p', 'source:web-dl', 'codec-video:x265-hevc', 'langue-audio:vo', 'genre:animation'],
            'tags' => ['Compilation', 'Animation', 'Remasterisé'],
            'description' => "Les courts-métrages d'animation qui ont façonné Disney.\n\n- 36 films restaurés\n- VO, sous-titres multilingues",
            'days_ago' => 8,
            'seeders' => 12,
            'leechers' => 1,
            'completed' => 174,
            'freeleech' => false,
            'exclusive' => true,
            'screenshots' => 2,
            'files' => [
                ['path' => 'silly-symphonies/01-skeleton-dance.mkv', 'size' => 800_000_000],
                ['path' => 'silly-symphonies/02-goddess-of-spring.mkv', 'size' => 790_000_000],
            ],
            'comments' => [],
        ],
        [
            'title' => 'Airbus A320 — Manuel de vol en français',
            'category' => 'livres-bd',
            'attributes' => ['format:pdf', 'type:manuel', 'langue:francais'],
            'tags' => ['PDF', 'Aéronautique', 'Manuel'],
            'description' => "Le manuel de référence du pilote de ligne.\n\n- 420 pages, versions 2019\n- Index complet et signets",
            'days_ago' => 25,
            'seeders' => 5,
            'leechers' => 0,
            'completed' => 63,
            'freeleech' => false,
            'screenshots' => 0,
            'files' => [
                ['path' => 'airbus-a320-manual-fr.pdf', 'size' => 58_000_000],
            ],
            'comments' => [],
        ],
    ];

    $screenshotDir = dirname(__DIR__, 2) . '/storage/uploads/torrents';

    if (!is_dir($screenshotDir)) {
        @mkdir($screenshotDir, 0o700, true);
    }

    $count = 0;

    foreach ($torrents as $torrent) {
        $infoHash = sha1('atlastorrent-seed-' . $torrent['title']);
        $categoryId = (int) $connection->scalar(
            'SELECT `id` FROM `torrent_categories` WHERE `slug` = :s',
            ['s' => $torrent['category']],
        );

        if ($categoryId === 0) {
            continue;
        }

        $size = array_sum(array_map(static fn (array $f): int => $f['size'], $torrent['files']));

        $connection->execute(
            'INSERT INTO `torrents` (
                `category_id`, `uploader_id`, `title`, `info_hash`, `description`,
                `description_rendered`, `size_bytes`, `file_count`, `seeders`,
                `leechers`, `times_completed`, `is_freeleech`, `is_exclusive`, `status`, `created_at`
             ) VALUES (:category, :uploader, :title, :hash, :description, :rendered,
                :size, :files, :seeders, :leechers, :completed, :freeleech, :exclusive, \'active\', :created_at)
             ON DUPLICATE KEY UPDATE
                `category_id` = VALUES(`category_id`),
                `uploader_id` = VALUES(`uploader_id`),
                `title` = VALUES(`title`),
                `description` = VALUES(`description`),
                `description_rendered` = VALUES(`description_rendered`),
                `size_bytes` = VALUES(`size_bytes`),
                `file_count` = VALUES(`file_count`),
                `seeders` = VALUES(`seeders`),
                `leechers` = VALUES(`leechers`),
                `times_completed` = VALUES(`times_completed`),
                `is_freeleech` = VALUES(`is_freeleech`),
                `is_exclusive` = VALUES(`is_exclusive`),
                `status` = VALUES(`status`),
                `created_at` = VALUES(`created_at`)',
            [
                'category' => $categoryId,
                'uploader' => $uploader,
                'title' => $torrent['title'],
                'hash' => $infoHash,
                'description' => $torrent['description'],
                'rendered' => $renderer->render($torrent['description']),
                'size' => $size,
                'files' => count($torrent['files']),
                'seeders' => $torrent['seeders'],
                'leechers' => $torrent['leechers'],
                'completed' => $torrent['completed'],
                'freeleech' => $torrent['freeleech'] ? 1 : 0,
                'exclusive' => ($torrent['exclusive'] ?? false) ? 1 : 0,
                'created_at' => date('Y-m-d H:i:s', time() - $torrent['days_ago'] * 86400),
            ],
        );

        $torrentId = (int) $connection->scalar(
            'SELECT `id` FROM `torrents` WHERE `info_hash` = :hash',
            ['hash' => $infoHash],
        );

        $connection->execute(
            'DELETE FROM `torrent_files` WHERE `torrent_id` = :id',
            ['id' => $torrentId],
        );

        // Fiche technique reconstituée : le catalogue de démonstration doit
        // montrer le rendu réel, pas des cartes sans fiche.
        $connection->execute(
            'UPDATE `torrents` SET `nfo` = :nfo, `nfo_source` = \'generated\' WHERE `id` = :id',
            [
                'id' => $torrentId,
                'nfo' => (new \AtlasTorrent\Services\Torrent\NfoGenerator())->generate(
                    [
                        'name' => $torrent['title'],
                        'info_hash' => $infoHash,
                        'size' => $size,
                        'files' => array_map(
                            static fn (array $f): array => ['path' => $f['path'], 'size' => $f['size']],
                            $torrent['files'],
                        ),
                        'is_public' => false,
                    ],
                    [
                        'title' => $torrent['title'],
                        'category' => (string) $connection->scalar(
                            'SELECT `name` FROM `torrent_categories` WHERE `id` = :id',
                            ['id' => $categoryId],
                        ),
                        'uploader' => 'Veldra',
                        'exclusive' => $torrent['exclusive'] ?? false,
                        'description' => $torrent['description'],
                    ],
                ),
            ],
        );

        // Attributs du seed, notés « groupe:valeur ». Réappliqués à chaque
        // passage pour que le catalogue de démonstration reste cohérent avec
        // le fichier de définitions.
        $connection->execute('DELETE FROM `torrent_attributes` WHERE `torrent_id` = :id', ['id' => $torrentId]);

        foreach ($torrent['attributes'] ?? [] as $reference) {
            [$groupSlug, $valueSlug] = explode(':', $reference, 2);

            $connection->execute(
                'INSERT IGNORE INTO `torrent_attributes` (`torrent_id`, `value_id`)
                 SELECT :torrent, v.`id`
                 FROM `torrent_attribute_values` v
                 JOIN `torrent_attribute_groups` g ON g.`id` = v.`group_id`
                 WHERE g.`category_id` = :category AND g.`slug` = :group AND v.`slug` = :value',
                [
                    'torrent' => $torrentId,
                    'category' => $categoryId,
                    'group' => $groupSlug,
                    'value' => $valueSlug,
                ],
            );
        }

        foreach (array_values($torrent['files']) as $index => $file) {
            $connection->execute(
                'INSERT INTO `torrent_files` (`torrent_id`, `path`, `size_bytes`, `position`)
                 VALUES (:torrent, :path, :size, :position)',
                ['torrent' => $torrentId, 'path' => $file['path'], 'size' => $file['size'], 'position' => $index],
            );
        }

        $connection->execute(
            'DELETE FROM `torrent_tag_torrent` WHERE `torrent_id` = :id',
            ['id' => $torrentId],
        );

        foreach ($torrent['tags'] as $tag) {
            $slug = slugify($tag);

            $connection->execute(
                'INSERT INTO `torrent_tags` (`name`, `slug`)
                 VALUES (:name, :slug)
                 ON DUPLICATE KEY UPDATE `name` = VALUES(`name`)',
                ['name' => $tag, 'slug' => $slug],
            );

            $tagId = (int) $connection->scalar('SELECT `id` FROM `torrent_tags` WHERE `slug` = :slug', ['slug' => $slug]);

            $connection->execute(
                'INSERT IGNORE INTO `torrent_tag_torrent` (`torrent_id`, `tag_id`)
                 VALUES (:torrent, :tag)',
                ['torrent' => $torrentId, 'tag' => $tagId],
            );
        }

        $connection->execute(
            'DELETE FROM `torrent_screenshots` WHERE `torrent_id` = :id',
            ['id' => $torrentId],
        );

        for ($i = 0; $i < $torrent['screenshots']; ++$i) {
            $filename = substr(sha1($infoHash . '-' . $i), 0, 32) . '.webp';
            $dimensions = generateScreenshot($screenshotDir . '/' . $filename, $torrent['title'], $i);

            $connection->execute(
                'INSERT INTO `torrent_screenshots` (`torrent_id`, `filename`, `width`, `height`, `position`)
                 VALUES (:torrent, :filename, :width, :height, :position)',
                ['torrent' => $torrentId, 'filename' => $filename, 'width' => $dimensions[0], 'height' => $dimensions[1], 'position' => $i],
            );
        }

        $connection->execute(
            'DELETE FROM `torrent_comments` WHERE `torrent_id` = :id',
            ['id' => $torrentId],
        );

        foreach ($torrent['comments'] as $comment) {
            $connection->execute(
                'INSERT INTO `torrent_comments` (`torrent_id`, `user_id`, `content`, `content_rendered`, `created_at`)
                 VALUES (:torrent, :user, :content, :rendered, :created_at)',
                [
                    'torrent' => $torrentId,
                    'user' => $uploader,
                    'content' => $comment['content'],
                    'rendered' => $renderer->render($comment['content']),
                    'created_at' => date('Y-m-d H:i:s', time() - $comment['days_ago'] * 86400),
                ],
            );
        }

        ++$count;
    }

    return $count;
};
