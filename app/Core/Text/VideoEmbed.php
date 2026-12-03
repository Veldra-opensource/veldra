<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Text;

/**
 * Intégration d'une vidéo externe dans un message du forum.
 *
 * La liste des plateformes est fermée : toute URL qui ne correspond à aucune
 * des regex ci-dessous n'est jamais intégrée. L'URL produite est construite
 * à partir de l'identifiant extrait (alphanumérique), jamais à partir de la
 * chaîne saisie — aucun javascript:, aucune autre origine (SECURITY.md).
 *
 * Les pages de lecture de chaque plateforme proposent un mode respectueux de
 * la vie privée, utilisé en priorité :
 * - YouTube  → youtube-nocookie
 * - Vimeo    → player.vimeo.com (lecteur propre, sans suivi du visionnage)
 * - Dailymotion → domaines officiels
 */
final class VideoEmbed
{
    private const PATTERNS = [
        'youtube' => [
            '#^https?://(?:www\.)?youtube\.com/watch\?v=([A-Za-z0-9_-]{11})#u',
            '#^https?://youtu\.be/([A-Za-z0-9_-]{11})#u',
            '#^https?://(?:www\.)?youtube\.com/embed/([A-Za-z0-9_-]{11})#u',
        ],
        'vimeo' => [
            '#^https?://(?:www\.)?vimeo\.com/(\d+)#u',
            '#^https?://player\.vimeo\.com/video/(\d+)#u',
        ],
        'dailymotion' => [
            '#^https?://(?:www\.)?dailymotion\.com/video/([a-z0-9]+)#u',
            '#^https?://(?:www\.)?dailymotion\.com/embed/video/([a-z0-9]+)#u',
            '#^https?://geo\.dailymotion\.com/player\.html\?video=([a-z0-9]+)#u',
        ],
    ];

    private const EMBED = [
        'youtube' => 'https://www.youtube-nocookie.com/embed/%s',
        'vimeo' => 'https://player.vimeo.com/video/%s',
        'dailymotion' => 'https://www.dailymotion.com/embed/video/%s',
    ];

    /**
     * Convertit une URL de vidéo en URL d'intégration, ou null si la
     * plateforme n'est pas reconnue.
     */
    public static function embedUrl(string $url): ?string
    {
        $url = trim($url);

        foreach (self::PATTERNS as $platform => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $url, $m) === 1) {
                    return sprintf(self::EMBED[$platform], $m[1]);
                }
            }
        }

        return null;
    }

    /**
     * Lecteur YouTube d'une ligne qui ne contient qu'un lien vers une vidéo :
     * URL nue, `[texte](url)` ou miniature cliquable `[![alt](img)](url)`.
     * C'est ainsi que les présentations de torrents proposent leur bande
     * annonce. Seul YouTube est concerné : les autres plateformes restent
     * réservées à la syntaxe explicite `![video](url)`.
     *
     * @param string $line Ligne déjà échappée par le rendu Markdown.
     */
    public static function youtubeFromLine(string $line): ?string
    {
        $patterns = [
            '#^\s*(https?://\S+)\s*$#u',
            '#^\s*\[[^\]\n]+\]\((https?://[^\s)]+)\)\s*$#u',
            '#^\s*\[!\[[^\]\n]*\]\([^\s)]+\)\]\((https?://[^\s)]+)\)\s*$#u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $line, $m) !== 1) {
                continue;
            }

            foreach (self::PATTERNS['youtube'] as $youtube) {
                if (preg_match($youtube, $m[1], $id) === 1) {
                    return sprintf(self::EMBED['youtube'], $id[1]);
                }
            }

            return null;
        }

        return null;
    }
}
