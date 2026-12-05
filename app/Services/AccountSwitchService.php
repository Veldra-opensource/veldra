<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Models\User;
use AtlasTorrent\Repositories\UserCredentialRepository;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Plusieurs comptes connectés dans un même navigateur, et bascule entre eux.
 *
 * Un seul compte est actif à la fois — celui que lit AuthService. Les autres
 * attendent dans la session, chacun avec une empreinte de ses secrets : on
 * ne peut y revenir sans mot de passe que tant que ni le mot de passe ni le
 * code secret n'ont changé. Une réinitialisation, un changement de secret ou
 * une suppression du compte le font donc sortir de la liste.
 *
 * Chaque bascule repart d'une session vide (seule la liste survit), avec un
 * nouvel identifiant et un nouveau jeton CSRF : une re-vérification du code
 * secret ou une console déverrouillée par un compte ne profite jamais à un
 * autre.
 *
 * Rien n'est journalisé : la liste vit dans la session, et disparaît avec elle.
 */
final class AccountSwitchService
{
    /** Clé de session : identifiant de compte => empreinte de ses secrets. */
    private const SESSION_KEY = '__linked_accounts';

    /** Comptes connectés en même temps, l'actif compris. */
    public const MAX_ACCOUNTS = 5;

    public function __construct(
        private readonly AuthService $auth,
        private readonly SessionStore $session,
        private readonly UserCredentialRepository $credentials,
        private readonly UserRepository $users,
        private readonly Config $config,
    ) {
    }

    /**
     * Comptes vers lesquels on peut basculer, sans le compte actif.
     *
     * Ceux dont les secrets ont changé, ou qui n'existent plus, sont retirés
     * au passage.
     *
     * @return list<User>
     */
    public function otherAccounts(): array
    {
        $comptes = [];
        $liste = $this->linked();

        foreach (array_keys($liste) as $userId) {
            $user = $this->stillValid($userId, $liste[$userId]) ? $this->users->findById($userId) : null;

            if ($user === null) {
                unset($liste[$userId]);

                continue;
            }

            $comptes[] = $user;
        }

        $this->store($liste);

        return $comptes;
    }

    public function canAddAccount(): bool
    {
        return count($this->linked()) + 1 < self::MAX_ACCOUNTS;
    }

    /**
     * Ajoute un compte dont les trois facteurs viennent d'être vérifiés, et
     * bascule dessus.
     *
     * L'appelant doit avoir passé LoginGate : cette méthode ne revérifie rien.
     */
    public function addVerified(int $userId): void
    {
        $this->switchSession($userId);
    }

    /**
     * Bascule vers un compte déjà connecté.
     *
     * Retourne false si le compte n'est pas dans la liste, ou si ses secrets
     * ont changé depuis : il faut alors se reconnecter normalement.
     */
    public function switchTo(int $userId): bool
    {
        $liste = $this->linked();

        if (!isset($liste[$userId])) {
            return false;
        }

        if (!$this->stillValid($userId, $liste[$userId])) {
            unset($liste[$userId]);
            $this->store($liste);

            return false;
        }

        $this->switchSession($userId);

        return true;
    }

    /**
     * Retire un compte de la liste, sans toucher au compte actif.
     */
    public function remove(int $userId): void
    {
        $liste = $this->linked();
        unset($liste[$userId]);
        $this->store($liste);
    }

    private function switchSession(int $userId): void
    {
        $liste = $this->linked();
        $actif = $this->auth->id();

        if ($actif !== null && $actif !== $userId) {
            $empreinte = $this->fingerprint($actif);

            if ($empreinte !== null) {
                $liste[$actif] = $empreinte;
            }
        }

        unset($liste[$userId]);

        // Au-delà du plafond, le compte resté le plus longtemps sans servir
        // sort le premier.
        while (count($liste) >= self::MAX_ACCOUNTS) {
            unset($liste[array_key_first($liste)]);
        }

        $this->auth->clearRememberedLogin();
        $this->session->flush();
        $this->auth->login($userId);
        $this->store($liste);
    }

    private function stillValid(int $userId, mixed $empreinte): bool
    {
        $actuelle = $this->fingerprint($userId);

        return is_string($empreinte) && $actuelle !== null && hash_equals($actuelle, $empreinte);
    }

    /**
     * Empreinte des secrets hachés du compte.
     *
     * Elle change dès que le mot de passe ou le code secret change. Elle est
     * signée avec la clé applicative : lire un fichier de session ne donne
     * rien qui serve à attaquer les hachés.
     */
    private function fingerprint(int $userId): ?string
    {
        $secrets = $this->credentials->findCredentialsById($userId);

        if ($secrets === null) {
            return null;
        }

        return hash_hmac(
            'sha256',
            $userId . "\0" . $secrets['password_hash'] . "\0" . $secrets['secret_code_hash'],
            (string) $this->config->get('app.key', ''),
        );
    }

    /**
     * @return array<int, string>
     */
    private function linked(): array
    {
        $liste = $this->session->get(self::SESSION_KEY, []);

        return is_array($liste) ? $liste : [];
    }

    /**
     * @param array<int, string> $liste
     */
    private function store(array $liste): void
    {
        if ($liste === []) {
            $this->session->forget(self::SESSION_KEY);

            return;
        }

        $this->session->put(self::SESSION_KEY, $liste);
    }
}
