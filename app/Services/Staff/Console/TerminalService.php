<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff\Console;

use AtlasTorrent\Core\Config;
use InvalidArgumentException;

/**
 * Terminal de la console : choisit où la commande s'exécute.
 *
 * « local » est le serveur web lui-même, avec l'utilisateur de PHP. Les autres
 * cibles sont lues dans le .env et jointes par SSH avec une clé dédiée, en
 * mode non interactif et avec vérification stricte de l'empreinte du serveur :
 * une cible inconnue ou une empreinte changée échouent au lieu de se connecter.
 */
final class TerminalService
{
    public const LOCAL = 'local';

    public function __construct(
        private readonly Config $config,
        private readonly ShellRunner $runner,
    ) {
    }

    /**
     * Cibles proposées, « local » en tête.
     *
     * @return array<string, string> nom → libellé
     */
    public function targets(): array
    {
        $targets = [self::LOCAL => 'Serveur web (local)'];

        foreach ($this->sshTargets() as $name => $target) {
            $targets[$name] = sprintf('%s (%s@%s)', $name, $target['user'], $target['host']);
        }

        return $targets;
    }

    /**
     * @return array{exit: int|null, output: string, timed_out: bool, truncated: bool, duration_ms: int}
     */
    public function run(string $target, string $command): array
    {
        if ($target === self::LOCAL) {
            return $this->runner->run(['/bin/sh', '-c', $command . ' 2>&1']);
        }

        $ssh = $this->sshTargets()[$target] ?? throw new InvalidArgumentException('Cible inconnue.');
        $key = (string) $this->config->get('console.ssh_key', '');
        $knownHosts = (string) $this->config->get('console.ssh_known_hosts', '');

        if ($key === '' || $knownHosts === '') {
            throw new InvalidArgumentException('Clé SSH ou fichier known_hosts non configuré (OWNER_CONSOLE_SSH_KEY, OWNER_CONSOLE_SSH_KNOWN_HOSTS).');
        }

        return $this->runner->run([
            'ssh',
            '-p', (string) $ssh['port'],
            '-i', $key,
            '-o', 'BatchMode=yes',
            '-o', 'IdentitiesOnly=yes',
            '-o', 'StrictHostKeyChecking=yes',
            '-o', 'UserKnownHostsFile=' . $knownHosts,
            '-o', 'ConnectTimeout=10',
            $ssh['user'] . '@' . $ssh['host'],
            '--',
            $command . ' 2>&1',
        ]);
    }

    /**
     * @return array<string, array{user: string, host: string, port: int}>
     */
    private function sshTargets(): array
    {
        $targets = [];
        $raw = (string) $this->config->get('console.ssh_targets', '');

        foreach (array_filter(array_map('trim', explode(',', $raw))) as $entry) {
            // Noms, utilisateurs et hôtes restreints : ils finissent en
            // arguments de ssh, une valeur commençant par « - » serait une option.
            if (preg_match('/^([a-z0-9_-]+)=([a-z_][a-z0-9_.-]*)@([a-z0-9][a-z0-9.-]*):(\d{1,5})$/i', $entry, $m) !== 1
                || $m[1] === self::LOCAL) {
                continue;
            }

            $targets[$m[1]] = ['user' => $m[2], 'host' => $m[3], 'port' => (int) $m[4]];
        }

        return $targets;
    }
}
