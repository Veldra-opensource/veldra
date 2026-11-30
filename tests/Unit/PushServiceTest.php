<?php

declare(strict_types=1);

use AtlasTorrent\Services\PushService;

return static function (TestRunner $test): void {
    $test->suite('Web Push');
    foreach (['https://fcm.googleapis.com/fcm/send/token', 'https://updates.push.services.mozilla.com/wpush/v2/token', 'https://wns2.notify.windows.com/token', 'https://web.push.apple.com/token'] as $endpoint) {
        $test->assert('endpoint autorisé : ' . $endpoint, PushService::validEndpoint($endpoint));
    }
    foreach (['http://fcm.googleapis.com/token', 'https://127.0.0.1/token', 'https://fcm.googleapis.com.evil.test/token', 'https://evilnotify.windows.com/token', 'https://user@fcm.googleapis.com/token', 'https://fcm.googleapis.com:8080/token'] as $endpoint) {
        $test->assert('endpoint refusé : ' . $endpoint, !PushService::validEndpoint($endpoint));
    }

    $service = (new ReflectionClass(PushService::class))->newInstanceWithoutConstructor();
    $encode = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    $browser = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $details = openssl_pkey_get_details($browser);
    $public = "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
    $auth = random_bytes(16);
    $payload = '{"title":"Notification de test"}';
    $encrypt = new ReflectionMethod(PushService::class, 'encryptPayload');
    $message = $encrypt->invoke($service, $payload, $encode($public), $encode($auth));

    // Décodage côté destinataire suivant RFC 8291 §3.4 et RFC 8188 §2.
    $salt = substr($message, 0, 16);
    $test->same('record size aes128gcm', 4096, unpack('N', substr($message, 16, 4))[1]);
    $test->same('point public non compressé de 65 octets', 65, ord($message[20]));
    $sender = substr($message, 21, 65);
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $sender;
    $senderKey = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
    $shared = openssl_pkey_derive($senderKey, $browser, 32);
    $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $public . $sender, $auth);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $clear = openssl_decrypt(substr($message, 86, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($message, -16));
    $test->same('notification déchiffrable par le destinataire', $payload . "\x02", $clear);
    $test->assert('nouvel aléa à chaque envoi', $message !== $encrypt->invoke($service, $payload, $encode($public), $encode($auth)));

    $pem = (new ReflectionMethod(PushService::class, 'privateKeyToPem'))->invoke($service, str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT));
    $restored = openssl_pkey_get_details(openssl_pkey_get_private($pem));
    $test->same('VAPID conserve la clé publique correspondant au secret', $details['key'], $restored['key']);
    $jwt = (new ReflectionMethod(PushService::class, 'buildVapidJwt'))->invoke($service,
        'https://fcm.googleapis.com/fcm/send/token', $encode(str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT)), 'mailto:test@example.invalid');
    [$jwtHeader, $jwtPayload, $jwtSignature] = explode('.', $jwt);
    $rawSignature = base64_decode(strtr($jwtSignature, '-_', '+/'));
    $derInteger = static function (string $value): string {
        $value = ltrim($value, "\0");
        if ($value === '' || ord($value[0]) >= 128) {
            $value = "\0" . $value;
        }
        return "\x02" . chr(strlen($value)) . $value;
    };
    $integers = $derInteger(substr($rawSignature, 0, 32)) . $derInteger(substr($rawSignature, 32, 32));
    $test->same('signature VAPID ES256 vérifiable', 1,
        openssl_verify($jwtHeader . '.' . $jwtPayload, "\x30" . chr(strlen($integers)) . $integers, $details['key'], OPENSSL_ALGO_SHA256));
    $claims = json_decode(base64_decode(strtr($jwtPayload, '-_', '+/')), true);
    $test->same('audience VAPID du service push', 'https://fcm.googleapis.com', $claims['aud']);
    $test->throws('clé navigateur invalide rejetée', InvalidArgumentException::class,
        fn () => $encrypt->invoke($service, $payload, $encode('invalid'), $encode($auth)));
};
