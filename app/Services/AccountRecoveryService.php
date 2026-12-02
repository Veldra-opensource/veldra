<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Security\Hash;
use AtlasTorrent\Core\Session\SessionFiles;
use AtlasTorrent\Repositories\MobileSessionRepository;
use AtlasTorrent\Repositories\UserCredentialRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Validators\CredentialStrength;
use AtlasTorrent\Validators\RegistrationValidator;
use SensitiveParameter;

/**
 * Récupération d'un compte sans adresse email.
 *
 * Le site ne connaît aucune adresse (FEATURES.md) : il n'existe donc aucun
 * canal pour envoyer un lien de réinitialisation. La récupération repose sur ce
 * que le membre sait encore.
 *
 * **Trois chemins, d'entropie décroissante :**
 *
 *  1. Code de récupération + pseudo → réinitialise le mot de passe. C'est le
 *     chemin prévu à l'inscription, et le plus solide : le code fait 40
 *     caractères et ne sert qu'une fois.
 *  2. Mot de passe + pseudo → réinitialise le code secret. Sûr aussi : le mot
 *     de passe fait au moins douze caractères.
 *  3. Code secret + pseudo → réinitialise le mot de passe.
 *
 * Le troisième mérite d'être nommé pour ce qu'il est : il ramène le compte de
 * trois facteurs à deux, et fait du code secret une clé complète plutôt qu'un
 * complément. Huit chiffres ne tiennent alors que par deux choses, toutes deux
 * en place ici : des codes non devinables (imposés à l'inscription comme à la
 * réinitialisation) et une limitation stricte des tentatives.
 *
 * Toute réinitialisation invalide les sessions ouvertes : si quelqu'un d'autre
 * était entré, il en sort.
 */
final class AccountRecoveryService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly UserRepository $users,
        private readonly UserCredentialRepository $credentials,
        private readonly RecoveryCodeService $recoveryCodes,
        private readonly Hash $hash,
        private readonly SessionFiles $sessions,
        private readonly ?MobileSessionRepository $mobileSessions = null,
    ) {
    }

    /**
     * Réinitialise le mot de passe, preuve faite du code secret.
     *
     * @throws ForbiddenException
     */
    public function resetPasswordWithSecretCode(
        string $username,
        #[SensitiveParameter] string $secretCode,
        #[SensitiveParameter] string $newPassword,
    ): void {
        $userId = $this->assertSecretCode($username, $secretCode);
        $this->writePassword($userId, $newPassword, $username);
    }

    /**
     * Réinitialise le mot de passe avec un code de récupération.
     *
     * @throws ForbiddenException
     */
    public function resetPasswordWithRecoveryCode(
        string $username,
        #[SensitiveParameter] string $recoveryCode,
        #[SensitiveParameter] string $newPassword,
    ): void {
        $user = $this->users->findByUsername($username);

        // Une vérification est faite même sans compte : sans elle, le temps de
        // réponse dirait si le pseudo existe.
        if ($user === null) {
            $this->hash->verifyDummy($recoveryCode);

            throw new ForbiddenException('Pseudo ou code de récupération incorrect.');
        }

        if (!$this->recoveryCodes->consume($user->id, $recoveryCode)) {
            throw new ForbiddenException('Pseudo ou code de récupération incorrect.');
        }

        $this->assertNotPreview($user->id);

        $this->writePassword($user->id, $newPassword, $username);
    }

    /**
     * Réinitialise le code secret, preuve faite du mot de passe.
     *
     * @throws ForbiddenException
     */
    public function resetSecretCode(
        string $username,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $newSecretCode,
    ): void {
        $credentials = $this->credentials->findCredentials($username);

        if ($credentials === null) {
            $this->hash->verifyDummy($password);

            throw new ForbiddenException('Pseudo ou mot de passe incorrect.');
        }

        if (!$this->hash->verify($password, (string) $credentials['password_hash'])) {
            throw new ForbiddenException('Pseudo ou mot de passe incorrect.');
        }

        $this->assertNotPreview((int) $credentials['id']);

        // Le nouveau code passe les mêmes règles qu'à l'inscription : sans
        // cela, la réinitialisation deviendrait le moyen de contourner
        // l'exigence de solidité.
        RegistrationValidator::assertSecretCodeStrength($newSecretCode);

        if ($this->hash->verify($newSecretCode, (string) $credentials['password_hash'])) {
            throw new ForbiddenException('Le code secret doit être différent du mot de passe.');
        }

        $this->connection->transaction(function () use ($credentials, $newSecretCode): void {
            $this->credentials->updateSecretCodeHash(
                (int) $credentials['id'],
                $this->hash->make($newSecretCode),
            );
        });

        $this->invalidateSessions((int) $credentials['id']);
    }

    /**
     * Vérifie le code secret d'un compte.
     *
     * @return int Identifiant du compte.
     * @throws ForbiddenException
     */
    private function assertSecretCode(string $username, #[SensitiveParameter] string $secretCode): int
    {
        $credentials = $this->credentials->findCredentials($username);

        if ($credentials === null) {
            $this->hash->verifyDummy($secretCode);

            throw new ForbiddenException('Pseudo ou code secret incorrect.');
        }

        $this->assertNotPreview((int) $credentials['id']);

        // Le code est comparé sous sa forme numérique, comme à la connexion :
        // « 04812345 » et « 4812345 » ne doivent pas donner deux hachages.
        if (!$this->hash->verify((string) (int) trim($secretCode), (string) $credentials['secret_code_hash'])) {
            throw new ForbiddenException('Pseudo ou code secret incorrect.');
        }

        return (int) $credentials['id'];
    }

    /**
     * @throws ForbiddenException
     */
    private function writePassword(int $userId, #[SensitiveParameter] string $newPassword, string $username): void
    {
        $this->assertPasswordStrength($newPassword, $username);

        $this->connection->transaction(function () use ($userId, $newPassword): void {
            $this->credentials->updatePasswordHash($userId, $this->hash->make($newPassword));
        });

        $this->invalidateSessions($userId);
    }

    /**
     * Mêmes exigences que partout ailleurs.
     *
     * Les règles étaient recopiées ici, et divergeaient donc en silence de
     * celles de l'inscription. Elles vivent maintenant dans CredentialStrength.
     *
     * @throws ForbiddenException
     */
    private function assertPasswordStrength(#[SensitiveParameter] string $password, string $username): void
    {
        $raisons = CredentialStrength::passwordFailures($password, $username);

        if ($raisons !== []) {
            throw new ForbiddenException($raisons[0]);
        }
    }

    /**
     * Ferme toutes les sessions du compte.
     *
     * Une réinitialisation sert souvent à reprendre un compte dont on a perdu
     * le contrôle : laisser vivre les sessions ouvertes reviendrait à rendre
     * la clé sans changer la serrure.
     */
    private function invalidateSessions(int $userId): void
    {
        // Les sessions sont des fichiers, pas des lignes : cette méthode visait
        // une table `sessions` qu'aucune ligne de code n'alimente. Elle ne
        // fermait donc rien, et une reprise de compte laissait l'ancienne
        // session ouverte — exactement ce que le commentaire ci-dessus
        // promettait d'empêcher.
        $this->sessions->forgetUser($userId);
        $this->mobileSessions?->revokeAllFor($userId);
    }

    /**
     * Le compte de démo ne peut jamais être modifié, même via les pages
     * publiques de récupération accessibles sans connexion.
     *
     * @throws ForbiddenException
     */
    private function assertNotPreview(int $userId): void
    {
        $user = $this->users->findById($userId);

        if ($user !== null && $user->isPreview) {
            throw new ForbiddenException('Ce compte est en lecture seule.');
        }
    }
}
