<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Bencode;

/**
 * Décodage Bencode (spécification BitTorrent).
 *
 * Lit un fichier .torrent déposé par un membre : donnée non fiable par
 * définition. Le décodeur est donc strict — il refuse tout ce qui s'écarte de
 * la spécification plutôt que de deviner — et borné, pour qu'un fichier forgé
 * ne puisse pas épuiser la mémoire ou la pile.
 *
 * Il expose aussi la position du dictionnaire `info` dans la source : le hash
 * d'un torrent est le SHA-1 de ces octets **tels qu'ils ont été reçus**.
 * Ré-encoder la structure décodée donnerait un hash différent au moindre écart
 * d'ordre ou d'encodage, et le torrent ne serait reconnu par aucun client.
 */
final class BencodeDecoder
{
    /** Profondeur d'imbrication au-delà de laquelle on refuse de descendre. */
    private const MAX_DEPTH = 32;

    private int $position = 0;

    /** Décalage et longueur du dictionnaire `info` de premier niveau. */
    private ?int $infoStart = null;
    private ?int $infoLength = null;

    private function __construct(private readonly string $source)
    {
    }

    /**
     * Décode une chaîne bencodée complète.
     *
     * @throws BencodeException Si la source est malformée ou incomplète.
     */
    public static function decode(string $source): mixed
    {
        return (new self($source))->run()[0];
    }

    /**
     * Décode et retourne en plus les octets bruts du dictionnaire `info`.
     *
     * @return array{0: mixed, 1: string|null}
     * @throws BencodeException
     */
    public static function decodeWithInfo(string $source): array
    {
        return (new self($source))->run();
    }

    /**
     * @return array{0: mixed, 1: string|null}
     */
    private function run(): array
    {
        if ($this->source === '') {
            throw new BencodeException('Fichier vide.');
        }

        $value = $this->readValue(0);

        if ($this->position !== strlen($this->source)) {
            throw new BencodeException('Données superflues après la fin du contenu.');
        }

        $info = $this->infoStart !== null && $this->infoLength !== null
            ? substr($this->source, $this->infoStart, $this->infoLength)
            : null;

        return [$value, $info];
    }

    private function readValue(int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new BencodeException('Structure trop imbriquée.');
        }

        return match ($this->peek()) {
            'i' => $this->readInteger(),
            'l' => $this->readList($depth),
            'd' => $this->readDictionary($depth),
            default => $this->readString(),
        };
    }

    private function readInteger(): int
    {
        $this->expect('i');
        $end = $this->find('e');
        $raw = substr($this->source, $this->position, $end - $this->position);

        // « i-0e », « i03e » et « ie » sont invalides : la spécification
        // n'admet qu'une seule écriture par valeur.
        if (preg_match('/^(0|-?[1-9][0-9]*)$/', $raw) !== 1) {
            throw new BencodeException('Entier mal formé.');
        }

        $this->position = $end + 1;

        return (int) $raw;
    }

    private function readString(): string
    {
        $colon = $this->find(':');
        $raw = substr($this->source, $this->position, $colon - $this->position);

        if (preg_match('/^(0|[1-9][0-9]*)$/', $raw) !== 1) {
            throw new BencodeException('Longueur de chaîne mal formée.');
        }

        $length = (int) $raw;
        $start = $colon + 1;

        if ($start + $length > strlen($this->source)) {
            throw new BencodeException('Chaîne tronquée.');
        }

        $this->position = $start + $length;

        return substr($this->source, $start, $length);
    }

    /**
     * @return array<int, mixed>
     */
    private function readList(int $depth): array
    {
        $this->expect('l');
        $items = [];

        while ($this->peek() !== 'e') {
            $items[] = $this->readValue($depth + 1);
        }

        ++$this->position;

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function readDictionary(int $depth): array
    {
        $this->expect('d');
        $entries = [];
        $previousKey = null;

        while ($this->peek() !== 'e') {
            $keyStart = $this->position;
            $key = $this->readString();

            if ($previousKey !== null && strcmp($key, $previousKey) <= 0) {
                throw new BencodeException('Clés de dictionnaire non triées ou dupliquées.');
            }

            $previousKey = $key;
            $valueStart = $this->position;
            $entries[$key] = $this->readValue($depth + 1);

            // Le dictionnaire `info` racine est repéré au vol : c'est sur ses
            // octets d'origine que se calcule le hash du torrent.
            if ($key === 'info' && $depth === 0 && $this->infoStart === null) {
                $this->infoStart = $valueStart;
                $this->infoLength = $this->position - $valueStart;
            }

            unset($keyStart);
        }

        ++$this->position;

        return $entries;
    }

    private function peek(): string
    {
        if ($this->position >= strlen($this->source)) {
            throw new BencodeException('Fin de fichier inattendue.');
        }

        return $this->source[$this->position];
    }

    private function expect(string $character): void
    {
        if ($this->peek() !== $character) {
            throw new BencodeException(sprintf('Caractère « %s » attendu.', $character));
        }

        ++$this->position;
    }

    private function find(string $character): int
    {
        $end = strpos($this->source, $character, $this->position);

        if ($end === false) {
            throw new BencodeException(sprintf('Séparateur « %s » introuvable.', $character));
        }

        return $end;
    }
}
