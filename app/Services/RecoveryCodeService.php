<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Security\Hash;
use AtlasTorrent\Repositories\RecoveryCodeRepository;
use AtlasTorrent\Repositories\SettingRepository;
use SensitiveParameter;

/**
 * Codes de récupération de compte.
 *
 * L'authentification se fait sans email (FEATURES.md) : un compte dont le mot
 * de passe et le code secret sont perdus serait définitivement inaccessible.
 * Un lot de codes à usage unique est donc remis à l'inscription, affiché une
 * seule fois, et stocké uniquement sous forme hachée.
 *
 * L'accès aux données passe par des repositories : un service n'écrit pas de
 * SQL (ARCHITECTURE.md).
 */
final class RecoveryCodeService
{
    private const DEFAULT_COUNT = 8;

    /** Nombre minimum de codes, pour qu'un lot reste utile. */
    private const MINIMUM_COUNT = 4;

    public function __construct(
        private readonly Connection $connection,
        private readonly Hash $hash,
        private readonly RecoveryCodeRepository $codes,
        private readonly SettingRepository $settings,
    ) {
    }

    /**
     * Génère un lot de codes et remplace les précédents.
     *
     * @return array<int, string> Codes en clair, à afficher une seule fois.
     */
    public function generateFor(int $userId, ?int $count = null): array
    {
        $count = $count ?? $this->configuredCount();

        return $this->connection->transaction(function () use ($userId, $count): array {
            $this->codes->deleteAllFor($userId);

            $codes = [];

            for ($i = 0; $i < $count; ++$i) {
                $code = $this->randomCode();
                $codes[] = $code;

                $this->codes->add($userId, $this->hash->make($code));
            }

            return $codes;
        });
    }

    /**
     * Consomme un code. Retourne false si aucun code inutilisé ne correspond.
     *
     * Le hachage étant salé, on ne peut pas retrouver le code par une requête :
     * il faut le comparer aux codes actifs du compte, d'où la boucle.
     */
    public function consume(int $userId, #[SensitiveParameter] string $code): bool
    {
        $normalized = $this->normalize($code);

        foreach ($this->codes->activeFor($userId) as $candidate) {
            if (!$this->hash->verify($normalized, (string) $candidate['code_hash'])) {
                continue;
            }

            // La condition d'usage unique est portée par la requête : deux
            // appels concurrents ne peuvent pas consommer le même code.
            return $this->codes->consume((int) $candidate['id']);
        }

        return false;
    }

    public function remainingFor(int $userId): int
    {
        return $this->codes->countActiveFor($userId);
    }

    /**
     * Code en base32 lisible, groupé par blocs de quatre.
     *
     * L'alphabet exclut I, L, O, U et les chiffres 0 et 1 : ces caractères se
     * confondent à la lecture, et un code recopié à la main doit rester fiable.
     */
    private function randomCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
        $length = strlen($alphabet);
        $code = '';

        for ($i = 0; $i < 12; ++$i) {
            if ($i > 0 && $i % 4 === 0) {
                $code .= '-';
            }

            $code .= $alphabet[random_int(0, $length - 1)];
        }

        return $code;
    }

    /**
     * Tolère la casse et l'absence de tirets à la saisie.
     */
    private function normalize(#[SensitiveParameter] string $code): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return implode('-', str_split($clean, 4));
    }

    private function configuredCount(): int
    {
        return max(
            self::MINIMUM_COUNT,
            $this->settings->integer('user.recovery_codes_count', self::DEFAULT_COUNT),
        );
    }
}
