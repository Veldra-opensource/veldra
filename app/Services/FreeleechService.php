<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Repositories\SettingRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * Freeleech en vigueur à un instant donné.
 *
 * Deux mécanismes, pilotés par les réglages admin :
 *   - un freeleech global, posé à la main, avec une fin optionnelle ;
 *   - un freeleech hebdomadaire récurrent (ex. « mercredi freeleech »).
 *
 * Un torrent reste freeleech s'il l'a été explicitement à l'upload, quoi qu'il
 * arrive par ailleurs. Le service est déterministe : aucune écriture, aucun
 * traitement différé, tout se décide à la lecture.
 */
final class FreeleechService
{
    /** Mercredi, au sens ISO 8601 (1 = lundi … 7 = dimanche). */
    public const DEFAULT_WEEKDAY = 3;

    /** Libellés des jours, indexés comme en base (1 = lundi … 7 = dimanche). */
    private const WEEKDAY_NAMES = [
        1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi',
        5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche',
    ];

    public function __construct(private readonly SettingRepository $settings)
    {
    }

    /**
     * Le freeleech global (manuel ou hebdomadaire) est-il en vigueur ?
     */
    public function isActive(DateTimeInterface $now = null): bool
    {
        $now ??= new DateTimeImmutable();

        if ($this->ended($now)) {
            return false;
        }

        if ($this->settings->boolean('torrent.freeleech_global')) {
            return true;
        }

        return $this->settings->boolean('torrent.freeleech_weekly')
            && (int) $now->format('N') === $this->settings->integer('torrent.freeleech_weekday', self::DEFAULT_WEEKDAY);
    }

    /**
     * Un torrent est freeleech à cet instant : marqué à l'upload, ou global.
     */
    public function isFreeleech(array $torrent, DateTimeInterface $now = null): bool
    {
        return ((int) ($torrent['is_freeleech'] ?? 0) === 1) || $this->isActive($now);
    }

    /**
     * Raison à afficher pendant un freeleech, sinon chaîne vide.
     *
     * La raison posée par l'admin a priorité ; à défaut, le mécanisme actif
     * fournit un libellé générique.
     */
    public function reason(DateTimeInterface $now = null): string
    {
        if (!$this->isActive($now)) {
            return '';
        }

        $raison = trim((string) $this->settings->value('torrent.freeleech_reason'));

        if ($raison !== '') {
            return $raison;
        }

        if ($this->settings->boolean('torrent.freeleech_global')) {
            return 'Freeleech global';
        }

        $weekday = $this->settings->integer('torrent.freeleech_weekday', self::DEFAULT_WEEKDAY);

        return (self::WEEKDAY_NAMES[$weekday] ?? 'J') . ' freeleech';
    }

    /**
     * État de l'événement global à pousser au tracker via l'API interne : il
     * applique l'événement à chaque annonce sans dépendre du web.
     *
     * @return array{active: bool, until_at: ?string, weekday: int}
     */
    public function eventState(): array
    {
        return [
            'active' => $this->settings->boolean('torrent.freeleech_global'),
            'until_at' => $this->untilSetting(),
            'weekday' => $this->settings->boolean('torrent.freeleech_weekly')
                ? $this->settings->integer('torrent.freeleech_weekday', self::DEFAULT_WEEKDAY)
                : 0,
        ];
    }

    /**
     * Applique une décision de freeleech.
     *
     * Écrire les quatre réglages ensemble plutôt qu'un par un : activer sans
     * poser la raison, ou lever sans effacer la date de fin, laisse le site
     * dans un état que personne n'a voulu.
     */
    public function apply(bool $active, string $reason, ?string $until, bool $weekly, int $weekday): void
    {
        $this->settings->set('torrent.freeleech_global', $active ? '1' : '0');
        $this->settings->set('torrent.freeleech_reason', trim($reason));

        // Une date de fin dépassée éteindrait immédiatement ce qu'on vient
        // d'allumer : mieux vaut n'en poser aucune que d'en poser une morte.
        $this->settings->set('torrent.freeleech_until', $this->normaliseUntil($until));

        $this->settings->set('torrent.freeleech_weekly', $weekly ? '1' : '0');
        $this->settings->set('torrent.freeleech_weekday', (string) max(1, min(7, $weekday)));
    }

    /**
     * @return string Chaîne vide si la date est absente ou illisible.
     */
    private function normaliseUntil(?string $until): string
    {
        $until = trim((string) $until);

        if ($until === '') {
            return '';
        }

        try {
            return (new DateTimeImmutable($until))->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Une date de fin posée et déjà passée coupe tout freeleech global,
     * hebdomadaire compris. Une valeur illisible n'arrête jamais l'événement.
     */
    private function ended(DateTimeImmutable $now): bool
    {
        $until = $this->untilSetting();

        if ($until === null) {
            return false;
        }

        try {
            return new DateTimeImmutable($until) <= $now;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Fin posée par l'admin, ou null si aucune n'est définie.
     */
    private function untilSetting(): ?string
    {
        $until = $this->settings->value('torrent.freeleech_until');

        return ($until === null || $until === '') ? null : $until;
    }
}
