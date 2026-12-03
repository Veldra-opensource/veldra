<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Session;

/**
 * Contrat de stockage de session.
 *
 * Les classes qui ont besoin de la session (Csrf, contrôleurs, middlewares)
 * dépendent de ce contrat et non de l'implémentation : le stockage peut passer
 * de fichiers à Redis, ou à un double en test, sans les toucher.
 */
interface SessionStore
{
    public function start(): void;

    public function get(string $key, mixed $default = null): mixed;

    public function put(string $key, mixed $value): void;

    public function has(string $key): bool;

    public function forget(string $key): void;

    public function pull(string $key, mixed $default = null): mixed;

    /** Valeur disponible uniquement à la requête suivante. */
    public function flash(string $key, mixed $value): void;

    public function getFlash(string $key, mixed $default = null): mixed;

    public function hasFlash(string $key): bool;

    /** Régénère l'identifiant après une élévation de privilège. */
    public function regenerate(): void;

    public function destroy(): void;

    /**
     * Vide toutes les données en gardant la session ouverte.
     *
     * Sert au changement de compte : rien de ce que le compte précédent a
     * déposé (vérification du code secret, console déverrouillée…) ne doit
     * profiter au suivant.
     */
    public function flush(): void;

    public function id(): string;
}
