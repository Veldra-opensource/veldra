<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\View;

use AtlasTorrent\Core\Exceptions\NotFoundException;
use Throwable;

/**
 * Moteur de rendu.
 *
 * Templates PHP simples, avec héritage de layout par sections. Une vue affiche :
 * elle ne contient ni SQL, ni logique métier, ni appel de service (CLAUDE.md).
 *
 * Toute variable interpolée doit passer par e() — l'échappement n'est pas
 * automatique, mais l'oublier est une faute de revue.
 */
final class View
{
    /** @var array<string, mixed> Données partagées par toutes les vues. */
    private array $shared = [];

    /** @var array<string, string> Sections rendues. */
    private array $sections = [];

    /** @var array<int, string> Pile des sections ouvertes. */
    private array $stack = [];

    private ?string $layout = null;

    public function __construct(private readonly string $path)
    {
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        // État remis à zéro : la même instance sert plusieurs rendus dans une
        // requête (une page d'erreur après un rendu interrompu, par exemple).
        $this->sections = [];
        $this->layout = null;

        $output = $this->evaluate($template, $data);

        // Une vue qui déclare un layout est enveloppée par celui-ci ; le layout
        // récupère son corps via la section "content".
        while ($this->layout !== null) {
            $layout = $this->layout;
            $this->layout = null;

            // La section ouverte par la vue avec start('content') fait foi.
            // Sa sortie brute ne sert de corps que si elle n'en a pas déclaré —
            // sinon on écraserait le contenu qu'elle vient de capturer.
            $this->sections['content'] ??= $output;

            $output = $this->evaluate($layout, $data);

            // Corps consommé : si ce layout en étend un autre, c'est sa propre
            // sortie qui deviendra le corps du suivant.
            unset($this->sections['content']);
        }

        return $output;
    }

    public function exists(string $template): bool
    {
        return is_readable($this->resolve($template));
    }

    /**
     * Déclare le layout parent depuis une vue.
     */
    public function extend(string $layout): void
    {
        $this->layout = $layout;
    }

    public function start(string $section): void
    {
        $this->stack[] = $section;
        ob_start();
    }

    public function stop(): void
    {
        $section = array_pop($this->stack);

        if ($section !== null) {
            $this->sections[$section] = (string) ob_get_clean();
        }
    }

    public function section(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    public function hasSection(string $name): bool
    {
        return isset($this->sections[$name]);
    }

    /**
     * Inclut un partiel ou un composant réutilisable.
     *
     * @param array<string, mixed> $data
     */
    public function include(string $template, array $data = []): string
    {
        return $this->evaluate($template, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function evaluate(string $template, array $data): string
    {
        $file = $this->resolve($template);

        if (!is_readable($file)) {
            throw new NotFoundException("Vue introuvable : {$template}");
        }

        $level = ob_get_level();
        ob_start();

        try {
            (function () use ($file, $data): void {
                extract($this->shared, EXTR_SKIP);
                extract($data, EXTR_OVERWRITE);
                $view = $this;

                require $file;
            })();
        } catch (Throwable $exception) {
            // Vide les tampons ouverts par la vue avant de propager, sinon une
            // erreur au milieu d'un rendu laisserait du HTML partiel en sortie.
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $exception;
        }

        return (string) ob_get_clean();
    }

    private function resolve(string $template): string
    {
        // Le nom de vue est pointé ("torrents.index") et ne peut pas remonter
        // l'arborescence.
        $relative = str_replace(['.', '\\', "\0"], ['/', '/', ''], $template);
        $relative = str_replace('..', '', $relative);

        return $this->path . '/' . trim($relative, '/') . '.php';
    }
}
