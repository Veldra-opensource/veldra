<?php

declare(strict_types=1);

namespace AtlasTorrent\Models;

/**
 * Représentation d'un compte utilisateur.
 *
 * Objet immuable : il porte les données, jamais la logique métier ni l'accès
 * à la base (ARCHITECTURE.md). Les secrets — hachés — restent volontairement
 * hors de cette classe : seul le service d'authentification les manipule, ce
 * qui évite qu'un hash se retrouve dans une vue ou une réponse JSON.
 */
final readonly class User
{
    /** Volume net qui fait varier le ratio d'une unité (10 Gio). */
    public const RATIO_UNIT_BYTES = 10_737_418_240;

    /** Paliers d'appréciation du ratio : bon à partir de 1, à surveiller dès 0,4. */
    public const RATIO_GOOD = 1.0;
    public const RATIO_FAIR = 0.4;

    public function __construct(
        public int $id,
        public string $username,
        public int $primaryRoleId,
        public int $uploaded,
        public int $creditedUpload,
        public int $downloaded,
        public int $seedtimeSeconds,
        public float $bonusPoints,
        public int $invites,
        public int $experience,
        public int $level,
        public int $reputation,
        public int $restrictionLevel,
        public bool $isPreview,
        public ?string $avatarPath,
        public ?string $bannerPath,
        public ?string $signature,
        public string $theme,
        public string $createdAt,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            username: (string) $row['username'],
            primaryRoleId: (int) $row['primary_role_id'],
            uploaded: (int) $row['uploaded'],
            creditedUpload: (int) ($row['credited_upload'] ?? 0),
            downloaded: (int) $row['downloaded'],
            seedtimeSeconds: (int) $row['seedtime_seconds'],
            bonusPoints: (float) $row['bonus_points'],
            invites: (int) ($row['invites'] ?? 0),
            experience: (int) $row['experience'],
            level: (int) $row['level'],
            reputation: (int) $row['reputation'],
            restrictionLevel: (int) $row['restriction_level'],
            isPreview: (bool) ($row['is_preview'] ?? false),
            avatarPath: $row['avatar_path'] !== null ? (string) $row['avatar_path'] : null,
            bannerPath: $row['banner_path'] !== null ? (string) $row['banner_path'] : null,
            signature: $row['signature'] !== null ? (string) $row['signature'] : null,
            theme: (string) $row['theme'],
            createdAt: (string) $row['created_at'],
        );
    }

    /**
     * Upload effectif : le partage réel remonté du tracker, augmenté de l'upload
     * acheté avec les points bonus.
     */
    public function effectiveUpload(): int
    {
        return $this->uploaded + $this->creditedUpload;
    }

    /**
     * Ratio de partage.
     *
     * Le ratio est un solde, pas une division : chaque tranche de 10 Gio
     * envoyée vaut +1, chaque tranche téléchargée vaut −1. Une division
     * envoyé ÷ reçu s'envolait dès que le téléchargement était faible
     * (9,55 Go envoyés pour 270 Mo reçus donnaient 36) ; ici 10 Go partagés
     * font 1, et il faut 500 Go de solde net pour atteindre 50.
     *
     * Null tant que rien n'a circulé. Le ratio porte sur l'upload effectif :
     * l'upload acheté avec les points bonus compte (FEATURES.md), sans
     * toucher à l'upload réel qui alimente le classement.
     */
    public function ratio(): ?float
    {
        if ($this->effectiveUpload() === 0 && $this->downloaded === 0) {
            return null;
        }

        return self::ratioOf($this->effectiveUpload(), $this->downloaded);
    }

    /**
     * Ratio d'un volume envoyé et d'un volume reçu, en octets.
     */
    public static function ratioOf(int $sent, int $received): float
    {
        return ($sent - $received) / self::RATIO_UNIT_BYTES;
    }

    /**
     * Ancienneté du compte, en jours révolus.
     *
     * Bornée à zéro : quelques secondes d'écart entre l'horloge de la base et
     * celle de PHP — ou un décalage de fuseau — suffisent à rendre la
     * différence négative, et floor() la transformerait en « -1 jour ».
     *
     * Le calcul vit ici plutôt que chez ses appelants : il était recopié dans
     * le tableau de bord et dans l'attribution des badges, et la correction
     * n'avait été appliquée qu'à un seul des deux.
     */
    public function seniorityDays(): int
    {
        $created = strtotime($this->createdAt);

        if ($created === false) {
            return 0;
        }

        return max(0, (int) floor((time() - $created) / 86400));
    }

    /**
     * Un compte restreint garde l'accès à son profil mais perd tout ou partie
     * des fonctions (ANTI_ABUSE.md). Aucun compte n'est jamais supprimé.
     */
    public function isRestricted(): bool
    {
        return $this->restrictionLevel > 0;
    }

    public function canDownload(): bool
    {
        return $this->restrictionLevel < 3;
    }
}
