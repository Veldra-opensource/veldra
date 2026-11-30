<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Config;

/**
 * Chiffrement symétrique AES-256-GCM.
 *
 * Utilisé pour les données sensibles stockées en base (chat du staff, etc.).
 * Le clair passe en base64(iv ‖ tag ‖ ciphertext) : 12 octets d'IV, 16 octets
 * de tag d'authentification, puis le chiffré. La clé vient de .env.
 *
 * @see docs/SECURITY.md — Zero Log, chiffrement au repos
 */
final class EncryptionService
{
    private string $key;

    private const ALGO = 'aes-256-gcm';
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;

    public function __construct(private readonly Config $config)
    {
        $hex = (string) $this->config->get('security.encryption.staff_chat_key', '');
        if ($hex === '' || !ctype_xdigit($hex) || strlen($hex) !== 64) {
            throw new \RuntimeException('STAFF_CHAT_KEY manquante ou invalide dans .env');
        }
        $this->key = hex2bin($hex);
    }

    /**
     * Chiffre une chaîne et retourne une valeur base64 sûre pour SQL.
     */
    public function encrypt(string $plaintext): string
    {
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::ALGO,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );
        if ($ciphertext === false) {
            throw new \RuntimeException('Échec du chiffrement : ' . openssl_error_string());
        }
        return base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Déchiffre une valeur base64 produite par encrypt().
     */
    public function decrypt(string $encoded): string
    {
        $data = base64_decode($encoded, true);
        if ($data === false || strlen($data) < self::IV_LENGTH + self::TAG_LENGTH) {
            throw new \RuntimeException('Données chiffrées corrompues');
        }
        $iv = substr($data, 0, self::IV_LENGTH);
        $tag = substr($data, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($data, self::IV_LENGTH + self::TAG_LENGTH);
        $plaintext = openssl_decrypt(
            $ciphertext,
            self::ALGO,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );
        if ($plaintext === false) {
            throw new \RuntimeException('Déchiffrement échoué (clé incorrecte ou données corrompues)');
        }
        return $plaintext;
    }

    /**
     * Tente de déchiffrer ; retourne le texte brut si la donnée n'est pas
     * chiffrée (rétrocompatibilité avec du contenu en clair).
     */
    public function tryDecrypt(string $value): string
    {
        $decoded = base64_decode($value, true);
        if ($decoded === false || strlen($decoded) < self::IV_LENGTH + self::TAG_LENGTH + 1) {
            return $value;
        }
        try {
            return $this->decrypt($value);
        } catch (\RuntimeException) {
            return $value;
        }
    }
}
