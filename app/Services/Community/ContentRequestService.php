<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Community;

use AtlasTorrent\Repositories\ContentRequestRepository;

/**
 * Demandes de contenu : création, liste, remplissage et annulation.
 */
final class ContentRequestService
{
    public function __construct(
        private readonly ContentRequestRepository $requests,
    ) {
    }

    /**
     * Crée une demande après avoir normalisé les champs (la validation des
     * règles est faite en amont par le contrôleur).
     */
    public function create(int $userId, string $title, ?string $description, ?int $categoryId, ?int $year, ?string $referenceUrl): int
    {
        $title = trim($title);

        if ($description !== null) {
            $description = trim($description);
            $description = $description === '' ? null : $description;
        }

        if ($referenceUrl !== null) {
            $referenceUrl = trim($referenceUrl);
            $referenceUrl = $referenceUrl === '' ? null : $referenceUrl;
        }

        return $this->requests->create($userId, $title, $description, $categoryId, $year, $referenceUrl);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->requests->find($id);
    }

    /**
     * Page de demandes : items, pagination.
     *
     * @return array{items: array<int, mixed>, page: int, perPage: int, total: int, pages: int}
     */
    public function paginated(int $page, int $perPage): array
    {
        $page = max(1, $page);
        $total = $this->requests->count();
        $pages = max(1, (int) ceil($total / $perPage));

        return [
            'items' => $this->requests->paginate($perPage, ($page - 1) * $perPage),
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ];
    }

    public function fill(int $requestId, ?int $torrentId): void
    {
        $this->requests->markFilled($requestId, $torrentId);
    }

    public function cancel(int $requestId, int $userId): bool
    {
        return $this->requests->deleteForUser($requestId, $userId);
    }
}
