<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Security;

use AtlasTorrent\Core\Cache\CacheInterface;
use SensitiveParameter;

/**
 * Hachage des secrets d'authentification.
 *
 * Argon2id avec sel unique, imposé par SECURITY.md. Sert au mot de passe
 * comme au code secret numérique : les deux sont des facteurs d'authentification
 * et ne sont jamais stockés en clair (colonnes `password_hash`, `secret_code_hash`).
 *
 * Le passkey du tracker, lui, relève d'un autre besoin — il doit être retrouvé
 * à chaque announce — et ne passe donc pas par cette classe.
 */
final class Hash
{
    /** Clé du hash factice partagé, voir verifyDummy(). */
    private const DUMMY_CACHE_KEY = 'security:dummy-hash';

    /**
     * @param array{memory_cost: int, time_cost: int, threads: int} $options
     */
    public function __construct(
        private readonly array $options,
        private readonly CacheInterface $cache,
    ) {
    }

    public function make(#[SensitiveParameter] string $value): string
    {
        return password_hash($value, PASSWORD_ARGON2ID, $this->options);
    }

    public function verify(#[SensitiveParameter] string $value, string $hash): bool
    {
        return password_verify($value, $hash);
    }

    /**
     * Indique qu'un hash a été produit avec des paramètres obsolètes.
     *
     * Permet de re-hacher silencieusement à la connexion quand le coût est
     * relevé, sans jamais demander à l'utilisateur de changer son secret.
     */
    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, $this->options);
    }

    /**
     * Vérification factice, au coût d'une vérification réelle.
     *
     * À appeler quand le compte n'existe pas, autant de fois qu'il y aurait eu
     * de facteurs à vérifier. Sans cela, la réponse serait mesurablement plus
     * rapide et révélerait l'existence d'un pseudo, ce que SECURITY.md interdit.
     *
     * Le hash factice est mis en cache : le régénérer à chaque appel ajouterait
     * une opération Argon2id et rendrait au contraire le chemin « compte
     * inexistant » plus *lent* que le chemin nominal — le même canal auxiliaire,
     * inversé.
     */
    public function verifyDummy(#[SensitiveParameter] string $value): bool
    {
        password_verify($value, $this->dummyHash());

        return false;
    }

    private function dummyHash(): string
    {
        $hash = $this->cache->remember(
            self::DUMMY_CACHE_KEY,
            0, // Sans expiration : sa valeur exacte n'a aucune importance.
            fn (): string => $this->make(bin2hex(random_bytes(16))),
        );

        // Le coût configuré a changé depuis la mise en cache : on régénère,
        // sinon la vérification factice ne coûterait plus le même prix qu'une
        // vérification réelle.
        if (!is_string($hash) || $this->needsRehash($hash)) {
            $hash = $this->make(bin2hex(random_bytes(16)));
            $this->cache->put(self::DUMMY_CACHE_KEY, $hash);
        }

        return $hash;
    }
}
