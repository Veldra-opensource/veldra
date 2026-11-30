<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Repositories\StaffNoteRepository;

/**
 * Notes partagées du staff — post-it persistants à côté du chat.
 *
 * Logique mince : le repository fait le travail, le service valide
 * les entrées et garde la cohérence des couleurs autorisées.
 */
final class StaffNoteService
{
    /** Couleurs disponibles pour les post-it. */
    public const COLORS = ['default', 'yellow', 'green', 'blue', 'red'];

    public function __construct(
        private readonly StaffNoteRepository $notes,
    ) {
    }

    /**
     * Notes récentes pour le panneau latéral du chat.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 20): array
    {
        return $this->notes->recent($limit);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->notes->find($id);
    }

    public function create(int $authorId, string $title, string $content, string $color = 'default'): int
    {
        $title = trim($title);
        $content = trim($content);

        if ($title === '' || $content === '') {
            throw new \InvalidArgumentException('Le titre et le contenu sont requis.');
        }

        if (!in_array($color, self::COLORS, true)) {
            $color = 'default';
        }

        return $this->notes->create($authorId, $title, $content, $color);
    }

    public function update(int $id, string $title, string $content): void
    {
        $title = trim($title);
        $content = trim($content);

        if ($title === '' || $content === '') {
            throw new \InvalidArgumentException('Le titre et le contenu sont requis.');
        }

        $this->notes->update($id, [
            'title' => mb_substr($title, 0, 190),
            'content' => $content,
        ]);
    }

    public function delete(int $id): void
    {
        $this->notes->delete($id);
    }
}
