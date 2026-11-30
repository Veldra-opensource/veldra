<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Repositories\SettingRepository;

/**
 * Événements d'upload : « ce week-end, l'upload compte double ».
 *
 * Le pendant du freeleech, côté envoi. Le freeleech allège ce qu'on prend ;
 * l'événement d'upload récompense ce qu'on donne — c'est le levier le plus
 * direct pour réveiller un catalogue qui s'endort, parce qu'il s'adresse à
 * ceux qui seedent déjà plutôt qu'à ceux qui téléchargent.
 *
 * Le service ne décide de rien à l'annonce : c'est le tracker qui applique le
 * facteur, et il en garde l'échéance. Le site se contente de le régler et de
 * le dire aux membres.
 */
final class UploadEventService
{
    /** Cent pour cent : l'upload est crédité tel quel. */
    public const SANS_EVENEMENT = 100;

    /** Facteur maximal accepté, pour qu'une faute de frappe reste réparable. */
    public const MAXIMUM = 1000;

    public function __construct(private readonly SettingRepository $settings)
    {
    }

    /**
     * Facteur en cours, en pourcentage.
     *
     * L'échéance est vérifiée ici aussi : un événement expiré ne doit plus
     * s'annoncer sur le site, même si personne n'a encore remis le réglage à
     * cent.
     */
    public function multiplier(): int
    {
        if (!$this->isActive()) {
            return self::SANS_EVENEMENT;
        }

        return max(
            self::SANS_EVENEMENT,
            min(self::MAXIMUM, $this->settings->integer('torrent.upload_multiplier', self::SANS_EVENEMENT)),
        );
    }

    /** Un événement est-il en cours ? */
    public function isActive(): bool
    {
        $facteur = $this->settings->integer('torrent.upload_multiplier', self::SANS_EVENEMENT);

        if ($facteur <= self::SANS_EVENEMENT) {
            return false;
        }

        $fin = $this->until();

        return $fin === null || strtotime($fin) > time();
    }

    /**
     * Fin de l'événement, ou null s'il n'a pas de terme.
     */
    public function until(): ?string
    {
        $fin = trim((string) $this->settings->value('torrent.upload_multiplier_until'));

        return $fin === '' || strtotime($fin) === false ? null : $fin;
    }

    /**
     * Libellé court, pour l'annoncer sur le catalogue.
     *
     * « ×2 » se lit d'un coup d'œil ; « 250 % » demande un calcul. Le facteur
     * n'étant pas toujours rond, la virgule n'apparaît qu'au besoin.
     */
    public function label(): string
    {
        $facteur = $this->multiplier() / 100;
        $rendu = fmod($facteur, 1.0) === 0.0
            ? (string) (int) $facteur
            : number_format($facteur, 1, ',', '');

        return 'Upload ×' . $rendu;
    }
}
