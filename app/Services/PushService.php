<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Repositories\PushSubscriptionRepository;
use AtlasTorrent\Repositories\SettingRepository;

/**
 * Envoi de notifications Web Push.
 *
 * Implémente le protocole Web Push (RFC 8291 + RFC 8292) en PHP pur, sans
 * dépendance externe : chiffrement AES-128-GCM + ECDH (P-256) pour la charge,
 * et signature JWT (ES256) pour l'authentification VAPID.
 *
 * Les clés VAPID sont stockées dans .env (privée) et settings (publique). La
 * clé privée n'entre jamais en base, jamais en log.
 */
final class PushService
{
    private const TTL = 2_419_200; // 28 jours

    public function __construct(
        private readonly PushSubscriptionRepository $subscriptions,
        private readonly SettingRepository $settings,
        private readonly Config $config,
        private readonly PreferenceService $preferences,
    ) {
    }

    /**
     * Envoie une notification push à tous les appareils d'un membre.
     *
     * Les erreurs réseau sont avalées : un navigateur fermé ou un endpoint
     * expiré ne doit pas interrompre le flux de notifications in-app. Les
     * endpoints qui répondent 410 Gone sont nettoyés.
     *
     * Le type de notification est résolu en domaine (forum, torrents, etc.)
     * pour vérifier la préférence push correspondante : un membre peut vouloir
     * les push pour les messages mais pas pour le forum.
     */
    public function send(int $userId, string $title, string $body, string $url, string $type = ''): void
    {
        // Préférence globale : si le push est désactivé, on ne fait rien.
        if (!$this->preferences->enabled($userId, 'push.enabled')) {
            return;
        }

        // Préférence par domaine : le type de notification mappe vers un groupe
        // (forum, torrents, messages, compte, moderation, site). Si la
        // préférence push de ce domaine est désactivée, on ne pousse pas.
        if ($type !== '' && isset(NotificationService::TYPES[$type])) {
            $domaine = NotificationService::TYPES[$type]['group'];
            $clePush = 'push.' . $domaine;

            if (!$this->preferences->enabled($userId, $clePush)) {
                return;
            }
        }

        $vapidPrivateKey = (string) ($this->config->get('push.vapid_private_key') ?? '');

        if ($vapidPrivateKey === '') {
            return; // Web Push non configuré : silencieux.
        }

        $vapidPublicKey = (string) ($this->settings->value('push.vapid_public_key') ?? '');

        if ($vapidPublicKey === '') {
            return;
        }

        $subject = (string) ($this->config->get('push.vapid_subject') ?? 'mailto:noreply@localhost');

        foreach ($this->subscriptions->forUser($userId) as $sub) {
            $this->sendToOne(
                (string) $sub['endpoint'],
                (string) $sub['p256dh_key'],
                (string) $sub['auth_key'],
                $vapidPublicKey,
                $vapidPrivateKey,
                $subject,
                $title,
                $body,
                $url,
            );
        }
    }

    private function sendToOne(
        string $endpoint,
        string $p256dh,
        string $auth,
        string $vapidPublicKey,
        string $vapidPrivateKey,
        string $subject,
        string $title,
        string $body,
        string $url,
    ): void {
        $payload = json_encode([
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'icon' => '/assets/img/icone-192.png',
            'badge' => '/assets/img/icone-192.png',
        ], JSON_THROW_ON_ERROR);

        try {
            $encrypted = $this->encryptPayload($payload, $p256dh, $auth);
            $jwt = $this->buildVapidJwt($endpoint, $vapidPrivateKey, $subject);
        } catch (\Throwable) {
            return; // Erreur de chiffrement : silencieux, ne pas casser le flux.
        }

        $headers = [
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'TTL: ' . self::TTL,
            'Authorization: vapid t=' . $jwt . ', k=' . $vapidPublicKey,
        ];

        $this->post($endpoint, $encrypted, $headers);
    }

    /**
     * Chiffre la charge utile selon RFC 8291 (aes128gcm + ECDH P-256).
     */
    private function encryptPayload(string $payload, string $p256dhB64, string $authB64): string
    {
        $userPublicKeyRaw = $this->base64UrlDecode($p256dhB64);
        $authSecret = $this->base64UrlDecode($authB64);
        if (strlen($userPublicKeyRaw) !== 65 || $userPublicKeyRaw[0] !== "\x04" || strlen($authSecret) !== 16 || strlen($payload) > 3993) {
            throw new \InvalidArgumentException('Abonnement ou charge push invalide.');
        }

        // Paire de clés éphémère ECDH P-256
        $serverKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        $details = openssl_pkey_get_details($serverKey);
        $serverPublicKeyRaw = "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
            . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        // Exporter la clé privée pour dériver le secret partagé
        openssl_pkey_export($serverKey, $serverPem);
        $serverPrivate = openssl_pkey_get_private($serverPem);

        // Charger la clé publique du navigateur
        $userPublicKey = $this->loadPublicKey($userPublicKeyRaw);

        // ECDH : secret partagé
        $sharedSecret = openssl_pkey_derive($userPublicKey, $serverPrivate, 32);
        if ($sharedSecret === false) {
            throw new \RuntimeException('Échec ECDH.');
        }

        // HKDF pour dériver la clé de contenu et le nonce
        $authInfo = 'WebPush: info' . "\0" . $userPublicKeyRaw . $serverPublicKeyRaw;
        $ikm = $this->hkdf($sharedSecret, $authSecret, $authInfo, 32);
        $salt = random_bytes(16);
        $cek = $this->hkdf($ikm, $salt, 'Content-Encoding: aes128gcm' . "\0", 16);
        $nonce = $this->hkdf($ikm, $salt, 'Content-Encoding: nonce' . "\0", 12);

        // Padding + chiffrement AES-128-GCM
        $plaintext = $payload . "\2";

        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($ciphertext === false) {
            throw new \RuntimeException('Échec du chiffrement push.');
        }

        // En-tête aes128gcm (RFC 8291 §2.2)
        $recordSize = pack('N', 4096);
        $keyIdLen = pack('C', strlen($serverPublicKeyRaw));
        $header = $salt . $recordSize . $keyIdLen . $serverPublicKeyRaw;

        return $header . $ciphertext . $tag;
    }

    /**
     * HKDF-SHA256 (RFC 5869).
     */
    private function hkdf(string $ikm, string $salt, string $info, int $length): string
    {
        if ($salt === '') {
            $salt = str_repeat("\0", 32);
        }

        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $okm = '';
        $t = '';
        $i = 0;

        while (strlen($okm) < $length) {
            ++$i;
            $t = hash_hmac('sha256', $t . $info . chr($i), $prk, true);
            $okm .= $t;
        }

        return substr($okm, 0, $length);
    }

    /**
     * Construit le JWT VAPID (ES256) pour l'authentification.
     */
    private function buildVapidJwt(string $endpoint, string $privateKeyB64, string $subject): string
    {
        $header = $this->base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_THROW_ON_ERROR));

        $origin = parse_url($endpoint, PHP_URL_HOST) ?? '';
        $audience = (parse_url($endpoint, PHP_URL_SCHEME) ?? 'https') . '://' . $origin;

        $payload = $this->base64UrlEncode(json_encode([
            'aud' => $audience,
            'exp' => time() + 12 * 3600,
            'sub' => $subject,
        ], JSON_THROW_ON_ERROR));

        $signingInput = $header . '.' . $payload;

        $pem = $this->privateKeyToPem($this->base64UrlDecode($privateKeyB64));
        $keyResource = openssl_pkey_get_private($pem);

        $signature = '';
        openssl_sign($signingInput, $signature, $keyResource, 'sha256');

        $rawSig = $this->derToRaw($signature);

        return $signingInput . '.' . $this->base64UrlEncode($rawSig);
    }

    /**
     * Convertit une clé privée P-256 raw (32 octets) en PEM EC PRIVATE KEY.
     */
    private function privateKeyToPem(string $raw): string
    {
        if (strlen($raw) !== 32) {
            throw new \InvalidArgumentException('Clé VAPID invalide.');
        }
        // Le point public est optionnel en SEC1 : OpenSSL le dérive du secret.
        $der = "\x30\x31\x02\x01\x01\x04\x20" . $raw
            . "\xa0\x0a\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";

        $pem = "-----BEGIN EC PRIVATE KEY-----\n";
        $pem .= chunk_split(base64_encode($der), 64, "\n");
        $pem .= "-----END EC PRIVATE KEY-----\n";

        return $pem;
    }

    /**
     * Convertit une signature ECDSA DER en format raw (r || s, 32 octets chacun).
     */
    private function derToRaw(string $der): string
    {
        $offset = 0;
        if (ord($der[$offset++]) !== 0x30) {
            return str_repeat("\0", 64);
        }
        $offset++; // longueur SEQUENCE

        $r = $this->readDerInteger($der, $offset);
        $s = $this->readDerInteger($der, $offset);

        return str_pad($r, 32, "\0", STR_PAD_LEFT) . str_pad($s, 32, "\0", STR_PAD_LEFT);
    }

    private function readDerInteger(string $der, int &$offset): string
    {
        if (ord($der[$offset++]) !== 0x02) {
            return '';
        }
        $len = ord($der[$offset++]);
        $value = substr($der, $offset, $len);
        $offset += $len;

        if (strlen($value) === 33 && $value[0] === "\0") {
            $value = substr($value, 1);
        }

        return $value;
    }

    private function loadPublicKey(string $raw): \OpenSSLAsymmetricKey
    {
        $der = "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01"
            . "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07"
            . "\x03\x42\x00" . $raw;

        $key = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
        if ($key === false) {
            throw new \InvalidArgumentException('Clé publique push invalide.');
        }

        return $key;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }

    /**
     * Requête HTTP POST. Les erreurs sont avalées : un endpoint mort ne doit
     * pas interrompre le flux. Les réponses 410/404 nettoient l'abonnement.
     */
    private function post(string $url, string $body, array $headers): void
    {
        if (!self::validEndpoint($url)) {
            return;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);

        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($status === 410 || $status === 404) {
            $this->subscriptions->purgeEndpoint($url);
        }
    }

    /** Les abonnements ne doivent jamais transformer le serveur en proxy HTTP. */
    public static function validEndpoint(string $endpoint): bool
    {
        $url = parse_url($endpoint);
        if ($url === false || ($url['scheme'] ?? '') !== 'https'
            || isset($url['user']) || isset($url['pass']) || isset($url['fragment'])
            || (isset($url['port']) && $url['port'] !== 443)) {
            return false;
        }

        $host = strtolower($url['host'] ?? '');

        return in_array($host, ['fcm.googleapis.com', 'updates.push.services.mozilla.com'], true)
            || preg_match('/^(?:[a-z0-9-]+\.)+(?:notify\.windows\.com|push\.apple\.com)$/D', $host) === 1;
    }
}
