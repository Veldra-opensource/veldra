<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Forum;

use AtlasTorrent\Core\Text\Markdown;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Rendu des contenus du forum.
 *
 * Le rendu et la résolution des mentions étaient recopiés dans chaque méthode
 * d'écriture. Les réunir ici garantit qu'un message créé, corrigé ou prévisualisé
 * passe exactement par le même traitement.
 *
 * Une mention n'est reconnue que si le compte existe : sans cette vérification,
 * n'importe quel « @mot » deviendrait un lien mort.
 */
final class ForumRenderer
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function render(string $content): string
    {
        return (new Markdown())->render($content, $this->mentionedUsers($content));
    }

    /**
     * Pseudos des membres réellement mentionnés dans un texte.
     *
     * @return array<int, string>
     */
    public function mentionedUsers(string $content): array
    {
        return $this->users->existingUsernames((new Markdown())->mentions($content));
    }
}
