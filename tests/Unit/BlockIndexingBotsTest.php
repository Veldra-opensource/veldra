<?php

declare(strict_types=1);

use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Middleware\BlockIndexingBots;

/**
 * Verrou anti-indexation : les robots connus reçoivent 403 sans jamais passer
 * la main, les navigateurs et les clients sans agent passent normalement.
 */
return static function (TestRunner $test): void {
    $test->suite('Blocage des robots et aspirateurs IA');

    $middleware = new BlockIndexingBots();

    $suivant = static fn (Request $request): Response => new Response('OK');

    $requete = static fn (?string $agent): Request => Request::create(
        'GET',
        '/',
        server: $agent === null ? [] : ['HTTP_USER_AGENT' => $agent],
    );

    $test->same('Googlebot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'), $suivant)->status());
    $test->same('Bingbot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'), $suivant)->status());
    $test->same('DuckDuckBot refusé', 403, $middleware->handle($requete('DuckDuckBot/1.1; (+http://duckduckgo.com/duckduckbot.html)'), $suivant)->status());
    $test->same('YandexBot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)'), $suivant)->status());

    $test->same('GPTBot refusé', 403, $middleware->handle($requete('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.2; +https://openai.com/gptbot'), $suivant)->status());
    $test->same('ChatGPT-User refusé', 403, $middleware->handle($requete('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot'), $suivant)->status());
    $test->same('ClaudeBot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)'), $suivant)->status());
    $test->same('anthropic-ai refusé', 403, $middleware->handle($requete('anthropic-ai/0.2'), $suivant)->status());
    $test->same('CCBot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; CCBot/2.0; https://commoncrawl.org/faq/)'), $suivant)->status());
    $test->same('PerplexityBot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; PerplexityBot/1.0; support@perplexity.ai)'), $suivant)->status());
    $test->same('Bytespider refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; Bytespider; spider-feedback@bytedance.com)'), $suivant)->status());
    $test->same('Amazonbot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; Amazonbot/0.1; +https://developer.amazon.com/support/amazonbot)'), $suivant)->status());
    $test->same('AhrefsBot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'), $suivant)->status());
    $test->same('Scrapy refusé', 403, $middleware->handle($requete('Scrapy/2.11.0 (+https://scrapy.org)'), $suivant)->status());
    $test->same('SemrushBot refusé', 403, $middleware->handle($requete('Mozilla/5.0 (compatible; SemrushBot/7.0; +http://www.semrush.com/bot.html)'), $suivant)->status());

    $test->same('réponse sans contenu pour un robot', 'Accès refusé.', $middleware->handle($requete('Googlebot'), $suivant)->content());

    $test->same('Chrome laissé passer', 200, $middleware->handle($requete('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36'), $suivant)->status());
    $test->same('Firefox laissé passer', 200, $middleware->handle($requete('Mozilla/5.0 (X11; Linux x86_64; rv:127.0) Gecko/20100101 Firefox/127.0'), $suivant)->status());
    $test->same('Safari laissé passer', 200, $middleware->handle($requete('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15'), $suivant)->status());
    $test->same('client sans User-Agent laissé passer', 200, $middleware->handle($requete(null), $suivant)->status());
    $test->same('agent inconnu contenant « bot » laissé passer', 200, $middleware->handle($requete('MonAppBot/1.0'), $suivant)->status());
};
