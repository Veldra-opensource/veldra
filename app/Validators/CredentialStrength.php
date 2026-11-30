<?php

declare(strict_types=1);

namespace AtlasTorrent\Validators;

use SensitiveParameter;

/**
 * Exigences de force sur le mot de passe et le code secret.
 *
 * Trois chemins mènent aux mêmes identifiants : l'inscription, la
 * récupération de compte, et le changement depuis les paramètres. Les règles
 * y étaient écrites trois fois, à trois niveaux d'exigence — l'inscription
 * refusait « aaaaaaaaaaaa », les paramètres l'acceptaient. Un mur solide
 * flanqué d'une porte ouverte ne protège rien : c'est le chemin le plus
 * permissif qui fixe la force réelle des comptes.
 *
 * D'où cette classe : un seul énoncé des règles, que les trois chemins
 * consultent. Elle ne lève pas d'exception — chaque appelant a la sienne,
 * `ValidationException` pour un formulaire, `ForbiddenException` pour un
 * service — et se contente de dire ce qui ne va pas.
 */
final class CredentialStrength
{
    /**
     * Longueur minimale du mot de passe.
     *
     * Volontairement seul critère de forme : imposer des classes de caractères
     * produit des mots de passe plus courts et plus prévisibles (« Motdepasse1! »
     * satisfait toutes les cases et ne résiste à rien). La longueur fait
     * l'essentiel du travail, les règles ci-dessous n'écartent que les cas
     * dégénérés.
     */
    public const PASSWORD_MIN = 12;

    /** Caractères distincts exigés : « azazazazazaz » atteint la longueur sans rien apporter. */
    private const PASSWORD_DISTINCT_MIN = 5;

    /** Longueur exigée du code secret, en chiffres. */
    public const SECRET_CODE_DIGITS = 8;

    /** Chiffres distincts exigés dans le code secret. */
    private const SECRET_DISTINCT_MIN = 4;

    /**
     * Mots de passe si répandus qu'ils sont essayés en premier.
     *
     * La liste est courte à dessein : elle ne remplace pas la longueur exigée,
     * elle écarte ce qu'une attaque tente dans ses cent premières secondes.
     * Comparaison sans casse et sans accents à l'appel.
     *
     * @var array<int, string>
     */
    private const COURANTS = [
        'motdepasse', 'password', 'azertyuiop', 'qwertyuiop', 'administrateur',
        'jenesaispas', 'changemedemande', 'iloveyou', 'bonjourbonjour',
        'password1234', 'motdepasse123', 'azerty123456', 'qwerty123456',
        '123456789012', 'abcdefghijkl', 'lemotdepasse',
    ];

    /**
     * Ce qui empêche ce mot de passe d'être accepté.
     *
     * Retourne toutes les raisons plutôt que la première : corriger un défaut
     * pour en découvrir un autre au coup suivant décourage plus qu'il n'aide.
     *
     * @return array<int, string> Vide si le mot de passe convient.
     */
    public static function passwordFailures(
        #[SensitiveParameter] string $password,
        string $username = '',
    ): array {
        $raisons = [];

        if (mb_strlen($password) < self::PASSWORD_MIN) {
            $raisons[] = sprintf('Le mot de passe doit faire au moins %d caractères.', self::PASSWORD_MIN);
        }

        if (count(array_unique(mb_str_split($password))) < self::PASSWORD_DISTINCT_MIN) {
            $raisons[] = 'Ce mot de passe est trop répétitif.';
        }

        if ($username !== '' && mb_stripos($password, $username) !== false) {
            $raisons[] = 'Le mot de passe ne doit pas contenir votre pseudo.';
        }

        if (self::estCourant($password)) {
            $raisons[] = 'Ce mot de passe est trop répandu pour protéger un compte.';
        }

        return $raisons;
    }

    /**
     * Ce qui empêche ce code secret d'être accepté.
     *
     * Le code secret n'est plus seulement un second facteur : depuis
     * l'ouverture de la récupération, il suffit — avec le pseudo — à reprendre
     * un compte. Huit chiffres ne valent alors que par leur imprévisibilité.
     *
     * @return array<int, string> Vide si le code convient.
     */
    public static function secretCodeFailures(#[SensitiveParameter] string $code): array
    {
        $chiffres = preg_replace('/\D/', '', $code) ?? '';
        $raisons = [];

        if (mb_strlen($chiffres) !== self::SECRET_CODE_DIGITS) {
            $raisons[] = sprintf('Le code secret doit compter exactement %d chiffres.', self::SECRET_CODE_DIGITS);

            // Les motifs ci-dessous se jugent sur un code de la bonne longueur :
            // les évaluer sur trois chiffres produirait des reproches absurdes.
            return $raisons;
        }

        // Un seul chiffre répété, ou deux valeurs alternées : 10 à 90
        // possibilités là où il devrait y en avoir cent millions.
        if (count(array_unique(str_split($chiffres))) < self::SECRET_DISTINCT_MIN) {
            $raisons[] = 'Ce code secret est trop répétitif : utilisez au moins quatre chiffres différents.';
        }

        if (self::formeUneSuite($chiffres)) {
            $raisons[] = 'Ce code secret forme une suite : choisissez-en un moins prévisible.';
        }

        // Une année de naissance suivie d'une date, ou une date répétée : deux
        // motifs que les proches devinent sans effort.
        if (preg_match('/^(\d{4})\1$/', $chiffres) === 1) {
            $raisons[] = 'Ce code secret répète le même bloc de chiffres.';
        }

        return $raisons;
    }

    /**
     * Le code secret est un second facteur : identique au mot de passe, il n'en
     * serait plus un.
     */
    public static function secretsIdentiques(
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $secretCode,
    ): bool {
        return $password === $secretCode;
    }

    private static function formeUneSuite(string $chiffres): bool
    {
        $croissante = true;
        $decroissante = true;

        for ($i = 1, $n = mb_strlen($chiffres); $i < $n; ++$i) {
            $ecart = (int) $chiffres[$i] - (int) $chiffres[$i - 1];
            $croissante = $croissante && $ecart === 1;
            $decroissante = $decroissante && $ecart === -1;
        }

        return $croissante || $decroissante;
    }

    private static function estCourant(#[SensitiveParameter] string $password): bool
    {
        $reduit = mb_strtolower($password);

        // Translittération pour que « mötdepasse » ne passe pas à côté de la
        // liste ; `iconv` peut échouer sur une saisie non convertible, auquel
        // cas la comparaison se fait sur la forme d'origine.
        $translittere = @iconv('UTF-8', 'ASCII//TRANSLIT', $reduit);

        if (is_string($translittere)) {
            $reduit = mb_strtolower($translittere);
        }

        return in_array($reduit, self::COURANTS, true);
    }
}
