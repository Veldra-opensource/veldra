<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Http\Middleware;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use Closure;

/**
 * Coupe la route aux robots d'indexation et aux aspirateurs IA.
 *
 * Le site est privé : robots.txt et la consigne noindex suffisent aux moteurs
 * respectueux, mais certains aspirateurs (entraînement d'IA notamment)
 * ignorent ces conventions. Ce verrou répond 403 à leurs agents connus avant
 * toute autre étape — pas de session ouverte, pas de contenu servi.
 */
final class BlockIndexingBots implements Middleware
{
    /**
     * Fragments d'User-Agent à refuser, comparés en minuscules.
     *
     * La liste couvre les moteurs de recherche généraux et les aspirateurs de
     * contenu connus. Un visiteur humain n'y correspond jamais : les fragments
     * sont suffisamment précis pour ne pas toucher les navigateurs.
     *
     * @var array<int, string>
     */
    private const AGENTS = [
        // Moteurs de recherche généraux.
        'googlebot',
        'bingbot',
        'duckduckbot',
        'baiduspider',
        'yandexbot',
        'sogou',
        'exabot',
        'ia_archiver',
        'slurp',
        'msnbot',
        'aolbuild',
        // Aspirateurs IA et outils d'entraînement (liste évolutive).
        'gptbot',
        'chatgpt-user',
        'oai-searchbot',
        'openai',
        'claudebot',
        'claude-web',
        'anthropic-ai',
        'ccbot',
        'commoncrawl',
        'perplexitybot',
        'perplexity-user',
        'bytespider',
        'applebot-extended',
        'google-extended',
        'google-cloudvertexbot',
        'amazonbot',
        'cohere-ai',
        'diffbot',
        'facebookbot',
        'meta-externalagent',
        'meta-externalfetcher',
        'timpibot',
        'youbot',
        'petalbot',
        'scrapy',
        'imagesift',
        'dataforseobot',
        'ahrefsbot',
        'semrushbot',
        'dotbot',
        'mj12bot',
        'barkrowler',
        'blexbot',
        'brightbot',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $agent = strtolower((string) $request->header('User-Agent'));

        if ($agent !== '') {
            foreach (self::AGENTS as $fragment) {
                if (str_contains($agent, $fragment)) {
                    return new Response(
                        'Accès refusé.',
                        403,
                        ['Content-Type' => 'text/plain; charset=UTF-8'],
                    );
                }
            }
        }

        return $next($request);
    }
}
