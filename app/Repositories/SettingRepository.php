<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Paramètres du site modifiables depuis l'administration.
 *
 * Complète `config/` sans le remplacer : `config/` porte ce qui relève du
 * déploiement (identifiants, chemins), cette table ce que le staff peut changer
 * à chaud.
 */
final class SettingRepository extends Repository
{
    protected string $table = 'settings';

    /**
     * Valeur brute d'un paramètre, ou null s'il n'existe pas.
     */
    public function value(string $key): ?string
    {
        $value = $this->connection->scalar(
            'SELECT `value` FROM `settings` WHERE `key` = :key',
            ['key' => $key],
        );

        return $value === null ? null : (string) $value;
    }

    /**
     * Valeur entière, avec repli si le paramètre est absent ou vide.
     */
    public function integer(string $key, int $default): int
    {
        $value = $this->value($key);

        return $value === null || $value === '' ? $default : (int) $value;
    }

    public function boolean(string $key, bool $default = false): bool
    {
        $value = $this->value($key);

        return $value === null ? $default : in_array($value, ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * Paramètres d'un groupe, indexés par clé.
     *
     * @return array<string, string|null>
     */
    public function group(string $group): array
    {
        $rows = $this->connection->select(
            'SELECT `key`, `value` FROM `settings` WHERE `group` = :group ORDER BY `key`',
            ['group' => $group],
        );

        $settings = [];

        foreach ($rows as $row) {
            $settings[(string) $row['key']] = $row['value'] === null ? null : (string) $row['value'];
        }

        return $settings;
    }

    public function set(string $key, ?string $value): void
    {
        $this->connection->execute(
            'UPDATE `settings` SET `value` = :value WHERE `key` = :key',
            ['value' => $value, 'key' => $key],
        );
    }

    /**
     * Écrit une valeur en la créant si nécessaire.
     *
     * La ligne complète est reprise au seeder, type compris ; ici seule la
     * valeur change, comme le ferait l'écran d'administration.
     */
    public function upsert(string $key, string $value): void
    {
        $this->connection->execute(
            'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`)
             VALUES (:key, :value, "string", "general", 0)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            ['key' => $key, 'value' => $value],
        );
    }
    /**
     * Tous les paramètres, groupés par groupe, pour l'écran d'administration.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function allByGroup(): array
    {
        $rows = $this->connection->select(
            'SELECT `key`, `value`, `type`, `group`, `description` FROM `settings` ORDER BY `group`, `key`'
        );

        $groups = [];

        foreach ($rows as $row) {
            $groups[(string) $row['group']][] = $row;
        }

        return $groups;
    }
}
