<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Bencode;

/**
 * Encodage Bencode (spécification BitTorrent).
 *
 * L'encodeur est volontairement minimal : seul ce que la génération d'un
 * fichier .torrent produit est couvert — entiers, chaînes binaires, listes et
 * dictionnaires à clés triées par ordre octet. Aucun décodage : la lecture
 * d'un fichier reçu à l'upload relèvera d'un autre outil.
 */
final class BencodeEncoder
{
    public static function encode(mixed $value): string
    {
        if (is_int($value)) {
            return 'i' . $value . 'e';
        }

        if (is_string($value)) {
            return strlen($value) . ':' . $value;
        }

        if (is_array($value)) {
            if ($value === []) {
                return 'le';
            }

            if (array_is_list($value)) {
                $out = 'l';
                foreach ($value as $item) {
                    $out .= self::encode($item);
                }

                return $out . 'e';
            }

            $out = 'd';
            ksort($value, SORT_STRING);

            foreach ($value as $key => $item) {
                $out .= self::encode((string) $key) . self::encode($item);
            }

            return $out . 'e';
        }

        if (is_bool($value)) {
            return $value ? 'i1e' : 'i0e';
        }

        if ($value === null) {
            return 'i0e';
        }

        throw new \InvalidArgumentException('Type non encodable en bencode: ' . get_debug_type($value));
    }
}
