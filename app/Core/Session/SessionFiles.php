<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Session;

/**
 * Accès au stockage des sessions, qui est un répertoire de fichiers.
 *
 * Les sessions vivent dans `storage/sessions`, servies par le gestionnaire
 * natif de PHP. Deux besoins ne passent pas par `$_SESSION`, parce qu'ils
 * portent sur les sessions **des autres** : couper celles d'un compte dont on
 * réinitialise les secrets, et balayer celles qui ont expiré.
 *
 * Une table `sessions` existe en base et n'est écrite par aucune ligne de code.
 * Les deux opérations ci-dessus la visaient : elles ne faisaient rien du tout,
 * silencieusement — une réinitialisation de mot de passe laissait vivre les
 * sessions ouvertes, et la purge annonçait « 0 session purgée » en permanence.
 */
final class SessionFiles
{
    /**
     * Clé sous laquelle l'identifiant du compte est rangé dans la session.
     *
     * Doit rester alignée sur AuthService : c'est elle qui permet de rattacher
     * un fichier à un compte sans démarrer la session correspondante.
     */
    private const USER_KEY = '__user_id';

    public function __construct(private readonly string $path)
    {
    }

    /**
     * Coupe toutes les sessions ouvertes d'un compte.
     *
     * @return int Nombre de sessions fermées.
     */
    public function forgetUser(int $userId): int
    {
        $ferme = 0;

        // Le gestionnaire natif sérialise en « clef|valeur » : on cherche
        // l'entrée exacte plutôt que de désérialiser, ce qui éviterait de
        // dépendre du format mais supposerait de démarrer chaque session.
        $motif = sprintf('%s|i:%d;', self::USER_KEY, $userId);

        foreach ($this->files() as $fichier) {
            $contenu = @file_get_contents($fichier);

            if ($contenu === false || !str_contains($contenu, $motif)) {
                continue;
            }

            if (@unlink($fichier)) {
                ++$ferme;
            }
        }

        return $ferme;
    }

    /**
     * Supprime les sessions inactives depuis plus longtemps que la durée de vie.
     *
     * La date de dernière écriture fait foi : c'est elle que PHP met à jour à
     * chaque requête, et elle reflète donc l'inactivité réelle.
     *
     * @return int Nombre de sessions purgées.
     */
    public function purgeExpired(int $lifetime): int
    {
        if ($lifetime <= 0) {
            return 0;
        }

        $limite = time() - $lifetime;
        $purgees = 0;

        foreach ($this->files() as $fichier) {
            $modifie = @filemtime($fichier);

            if ($modifie === false || $modifie >= $limite) {
                continue;
            }

            if (@unlink($fichier)) {
                ++$purgees;
            }
        }

        return $purgees;
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        if (!is_dir($this->path)) {
            return [];
        }

        return array_values(array_filter(
            glob($this->path . '/sess_*') ?: [],
            'is_file',
        ));
    }
}
