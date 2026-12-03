<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Mobile;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Repositories\BonusRepository;
use AtlasTorrent\Repositories\MobileWheelRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UploadCreditRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BonusService;
use AtlasTorrent\Services\TrackerSyncService;

/**
 * Roue de la fortune quotidienne, réservée à l'application mobile.
 *
 * Un tour gratuit par compte et par jour (jour de la base de données). Tout
 * est décidé ici : la limite (MobileWheelRepository::claimToday, atomique),
 * le tirage (random_int, générateur cryptographique) et le gain. L'application
 * ne fait qu'afficher la case renvoyée ; le code étant public, rien de ce
 * qu'elle envoie n'influence le résultat.
 *
 * Barème public (PRIZES), sur 1 000 :
 *   5 pts 38 % · 10 pts 25 % · 25 pts 15 % · 50 pts 6 % · 100 pts 2 %
 *   1 Go d'upload 10 % · 5 Go d'upload 3 % · freeleech perso 24 h 1 %
 *
 * Équilibre : l'espérance d'un tour vaut environ 18 points (13 en points,
 * 2,5 en upload au tarif de la boutique, 2,5 en freeleech), moins qu'une
 * journée de seed d'un seul torrent. La roue récompense la fidélité sans
 * concurrencer le seed, et on ne peut pas la rejouer.
 */
final class MobileWheelService
{
    public const REASON = 'mobile_wheel';

    private const GIGABYTE = 1024 ** 3;
    private const FREELEECH_SECONDS = 86400;

    /**
     * Cases de la roue, dans l'ordre d'affichage.
     *
     * @var list<array{id: string, kind: string, amount: int, weight: int, label: string}>
     */
    public const PRIZES = [
        ['id' => 'pts5', 'kind' => 'points', 'amount' => 5, 'weight' => 380, 'label' => '5 points'],
        ['id' => 'up1', 'kind' => 'upload', 'amount' => 1, 'weight' => 100, 'label' => '1 Go d’upload'],
        ['id' => 'pts10', 'kind' => 'points', 'amount' => 10, 'weight' => 250, 'label' => '10 points'],
        ['id' => 'pts50', 'kind' => 'points', 'amount' => 50, 'weight' => 60, 'label' => '50 points'],
        ['id' => 'pts25', 'kind' => 'points', 'amount' => 25, 'weight' => 150, 'label' => '25 points'],
        ['id' => 'up5', 'kind' => 'upload', 'amount' => 5, 'weight' => 30, 'label' => '5 Go d’upload'],
        ['id' => 'pts100', 'kind' => 'points', 'amount' => 100, 'weight' => 20, 'label' => '100 points'],
        ['id' => 'fl24', 'kind' => 'freeleech', 'amount' => 24, 'weight' => 10, 'label' => 'Freeleech 24 h'],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly MobileWheelRepository $wheel,
        private readonly SettingRepository $settings,
        private readonly BonusRepository $ledger,
        private readonly BonusService $bonus,
        private readonly UserRepository $users,
        private readonly UploadCreditRepository $credits,
        private readonly TrackerSyncService $tracker,
        private readonly MobileAchievementService $achievements,
    ) {
    }

    public function enabled(): bool
    {
        return $this->settings->boolean('mobile.wheel_enabled', true);
    }

    /**
     * État de la roue pour un membre, avec le barème et ses probabilités.
     *
     * @return array<string, mixed>
     */
    public function status(int $userId): array
    {
        $etat = $this->wheel->state($userId);
        $total = self::totalWeight();

        return [
            'enabled' => $this->enabled(),
            'available' => $this->enabled() && !$etat['spun_today'],
            'seconds_left' => $etat['seconds_left'],
            'streak' => $etat['streak'],
            'spins' => $etat['spins'],
            'prizes' => array_map(static fn (array $p): array => [
                'id' => $p['id'],
                'kind' => $p['kind'],
                'label' => $p['label'],
                'percent' => round($p['weight'] * 100 / $total, 1),
            ], self::PRIZES),
        ];
    }

    /**
     * Tourne la roue : réserve le tour du jour, tire la case, verse le gain.
     *
     * @return array{prize: array{id: string, kind: string, label: string}, index: int, message: string, achievements: list<string>, streak: int}
     * @throws HttpException
     */
    public function spin(int $userId): array
    {
        if (!$this->enabled()) {
            throw new HttpException(503, 'La roue est fermée pour le moment.');
        }

        $user = $this->users->findById($userId);

        // Mêmes exclusions que les mini-jeux : un compte sanctionné ou en
        // lecture seule ne gagne rien.
        if ($user === null || $user->isRestricted() || $user->isPreview) {
            throw new HttpException(403, 'La roue n’est pas accessible à ce compte.');
        }

        $fin = null;
        $resultat = $this->connection->transaction(function () use ($userId, &$fin): ?array {
            $tour = $this->wheel->claimToday($userId);

            if ($tour === null) {
                return null;
            }

            $index = self::draw(random_int(1, self::totalWeight()));
            $case = self::PRIZES[$index];
            $fin = $this->deliver($userId, $case, $tour['spins']);

            return ['index' => $index, 'streak' => $tour['streak'], 'spins' => $tour['spins']];
        });

        if ($resultat === null) {
            throw new HttpException(429, 'Vous avez déjà tourné la roue aujourd’hui. Revenez demain !');
        }

        // Après la transaction : le tracker est un service distinct, on ne le
        // prévient que d'un avantage réellement enregistré.
        if ($fin !== null) {
            $this->tracker->syncPersonalFreeleech($userId, $fin);
        }

        $case = self::PRIZES[$resultat['index']];
        $succes = array_values(array_filter([
            $resultat['spins'] === 1 ? $this->achievements->unlock($userId, MobileAchievementService::WHEEL_FIRST) : null,
            $resultat['streak'] >= MobileAchievementService::WHEEL_STREAK_GOAL
                ? $this->achievements->unlock($userId, MobileAchievementService::WHEEL_STREAK)
                : null,
            $case['kind'] === 'freeleech' ? $this->achievements->unlock($userId, MobileAchievementService::WHEEL_JACKPOT) : null,
        ]));

        return [
            'prize' => ['id' => $case['id'], 'kind' => $case['kind'], 'label' => $case['label']],
            'index' => $resultat['index'],
            'message' => match ($case['kind']) {
                'points' => sprintf('Vous gagnez %d points bonus !', $case['amount']),
                'upload' => sprintf('Vous gagnez %d Go d’upload crédité !', $case['amount']),
                default => sprintf('Freeleech personnel actif jusqu’au %s !', date('d/m/Y à H\\hi', (int) strtotime((string) $fin))),
            },
            'achievements' => $succes,
            'streak' => $resultat['streak'],
        ];
    }

    /**
     * Case correspondant à un tirage entre 1 et le poids total.
     */
    public static function draw(int $tirage): int
    {
        $cumul = 0;

        foreach (self::PRIZES as $index => $case) {
            $cumul += $case['weight'];

            if ($tirage <= $cumul) {
                return $index;
            }
        }

        return 0;
    }

    public static function totalWeight(): int
    {
        return array_sum(array_column(self::PRIZES, 'weight'));
    }

    /**
     * Verse le gain. Retourne la fin du freeleech quand c'en est un.
     *
     * Les points portent le numéro du tour comme sujet : la clé d'unicité du
     * registre interdit de verser deux fois le même tour.
     *
     * @param array{id: string, kind: string, amount: int, weight: int, label: string} $case
     */
    private function deliver(int $userId, array $case, int $tour): ?string
    {
        switch ($case['kind']) {
            case 'points':
                if ($this->ledger->record($userId, (float) $case['amount'], self::REASON, self::REASON, $tour)) {
                    $this->bonus->refresh($userId);
                }

                return null;

            case 'upload':
                $octets = $case['amount'] * self::GIGABYTE;
                $this->users->creditUpload($userId, $octets);
                $this->credits->add($userId, $octets, UploadCreditRepository::SOURCE_MOBILE_WHEEL);

                return null;

            default:
                return $this->users->extendFreeleech($userId, self::FREELEECH_SECONDS);
        }
    }
}
