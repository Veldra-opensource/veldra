<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Mobile;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Http\HttpClientInterface;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Core\Security\RateLimiter;

/**
 * Rapports de bug envoyés depuis l'application, publiés en issues GitHub.
 *
 * Le jeton GitHub ne quitte jamais le serveur : l'application, dont le code
 * est public, ne fait qu'envoyer le texte à cette route authentifiée. Le
 * serveur limite le rythme (par compte), nettoie le texte et crée l'issue.
 *
 * Vie privée : l'issue est publique, elle ne contient donc ni pseudo, ni
 * identifiant de compte, ni adresse IP. Tout ce qui ressemble à une adresse
 * IP, un e-mail, une passkey, un jeton ou un lien de veldra.cc avec paramètres
 * est masqué avant l'envoi, quoi que l'application ait déjà filtré. Rien
 * n'est conservé côté site (Zero Log) : seul le compteur anti-abus vit, le
 * temps de sa fenêtre.
 */
final class MobileBugReportService
{
    public const MAX_PER_HOUR = 3;
    public const MAX_PER_DAY = 8;

    public const TITLE_MAX = 120;
    public const DESCRIPTION_MAX = 4000;
    public const LOG_MAX = 6000;

    private const MASQUE = '[masqué]';

    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        private readonly RateLimiter $limiter,
        private readonly Logger $logger,
    ) {
    }

    public function enabled(): bool
    {
        return $this->token() !== '' && $this->repository() !== null;
    }

    /**
     * Crée l'issue et retourne son numéro et son adresse.
     *
     * @param array{title: string, description: string, steps?: string, app_version?: string, platform?: string, device?: string, screen?: string, log?: string} $rapport
     * @return array{number: int, url: string}
     * @throws HttpException
     */
    public function submit(int $userId, array $rapport): array
    {
        $depot = $this->repository();

        if ($this->token() === '' || $depot === null) {
            throw new HttpException(503, 'Les rapports de bug ne sont pas activés sur ce site.');
        }

        $heure = 'bug-report:h:' . $userId;
        $jour = 'bug-report:d:' . $userId;

        if ($this->limiter->tooManyAttempts($heure, self::MAX_PER_HOUR) || $this->limiter->tooManyAttempts($jour, self::MAX_PER_DAY)) {
            throw new HttpException(429, 'Vous avez envoyé beaucoup de rapports. Réessayez un peu plus tard.');
        }

        $titre = self::clean(self::cut($rapport['title'], self::TITLE_MAX));
        $description = self::clean(self::cut($rapport['description'], self::DESCRIPTION_MAX));

        if (mb_strlen(trim($titre)) < 5 || mb_strlen(trim($description)) < 10) {
            throw new HttpException(422, 'Décrivez le problème en quelques mots (titre et description).');
        }

        // Le compteur avance avant l'appel : un envoi qui échoue côté GitHub
        // compte quand même, sinon on pourrait marteler l'API en boucle.
        $this->limiter->hit($heure, 3600);
        $this->limiter->hit($jour, 86400);

        $reponse = $this->http->post(
            sprintf('%s/repos/%s/issues', rtrim((string) $this->config->get('github.bug_reports.api_base', 'https://api.github.com'), '/'), $depot),
            ['title' => '[App] ' . $titre, 'body' => self::body($rapport, $description)],
            [
                'Authorization' => 'Bearer ' . $this->token(),
                'Accept' => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => '2022-11-28',
                'User-Agent' => 'Veldra',
            ],
        );

        $issue = json_decode($reponse['body'], true);

        if ($reponse['status'] !== 201 || !is_array($issue) || !isset($issue['number'], $issue['html_url'])) {
            // Technique seulement : ni le texte du rapport, ni le compte.
            $this->logger->warning('Rapport de bug : création de l’issue refusée', ['status' => $reponse['status']]);

            throw new HttpException(502, 'GitHub n’a pas accepté le rapport. Réessayez plus tard.');
        }

        return ['number' => (int) $issue['number'], 'url' => (string) $issue['html_url']];
    }

    /**
     * Masque ce qui pourrait identifier quelqu'un ou ouvrir un accès.
     */
    public static function clean(string $texte): string
    {
        $motifs = [
            // Jetons de l'application et en-têtes d'authentification.
            '/veldra_[a-z]_[A-Za-z0-9_\-]+/',
            '/\b(Bearer|token)\s+[A-Za-z0-9._\-]{12,}/i',
            // Passkeys (32 caractères hexadécimaux) et empreintes plus longues.
            '/\b[a-f0-9]{32,}\b/i',
            // Paramètres d'URL (passkey=…, code=…) : on garde le chemin, pas la requête.
            '/(https?:\/\/[^\s?#]+)\?[^\s#]*/i',
            // Adresses e-mail.
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
            // Adresses IPv4 et IPv6.
            '/\b(?:\d{1,3}\.){3}\d{1,3}\b/',
            '/\b(?:[a-f0-9]{1,4}:){2,7}[a-f0-9]{1,4}\b/i',
        ];

        foreach ($motifs as $index => $motif) {
            $texte = (string) preg_replace($motif, $index === 3 ? '$1?' . self::MASQUE : self::MASQUE, $texte);
        }

        // Les @mentions GitHub préviendraient des inconnus : on les neutralise.
        return (string) preg_replace('/@(?=[A-Za-z0-9])/', "@\u{200B}", $texte);
    }

    /**
     * @param array<string, string> $rapport
     */
    private static function body(array $rapport, string $description): string
    {
        $info = static fn (string $cle, int $max): string => self::clean(self::cut((string) ($rapport[$cle] ?? ''), $max));

        $lignes = [
            '### Description',
            '',
            $description,
        ];

        if (($etapes = $info('steps', 2000)) !== '') {
            array_push($lignes, '', '### Étapes pour reproduire', '', $etapes);
        }

        array_push(
            $lignes,
            '',
            '### Environnement',
            '',
            '| | |',
            '|---|---|',
            '| Version de l’application | ' . self::cell($info('app_version', 40)) . ' |',
            '| Système | ' . self::cell($info('platform', 60)) . ' |',
            '| Appareil | ' . self::cell($info('device', 60)) . ' |',
            '| Écran | ' . self::cell($info('screen', 60)) . ' |',
        );

        if (($journal = $info('log', self::LOG_MAX)) !== '') {
            array_push($lignes, '', '<details><summary>Journal de l’application</summary>', '', '```text', str_replace('```', "'''", $journal), '```', '', '</details>');
        }

        array_push($lignes, '', '_Envoyé depuis l’application. Aucune donnée de compte n’est jointe._');

        return implode("\n", $lignes);
    }

    private static function cell(string $valeur): string
    {
        $valeur = trim(str_replace(['|', "\n", "\r"], ['/', ' ', ' '], $valeur));

        return $valeur === '' ? '—' : $valeur;
    }

    private static function cut(string $texte, int $max): string
    {
        return mb_substr(trim($texte), 0, $max);
    }

    private function token(): string
    {
        return (string) $this->config->get('github.bug_reports.token', '');
    }

    /**
     * Dépôt cible, seulement s'il a bien la forme « propriétaire/nom ».
     */
    private function repository(): ?string
    {
        $depot = (string) $this->config->get('github.bug_reports.repository', '');

        return preg_match('/^[A-Za-z0-9_.\-]+\/[A-Za-z0-9_.\-]+$/', $depot) === 1 ? $depot : null;
    }
}
