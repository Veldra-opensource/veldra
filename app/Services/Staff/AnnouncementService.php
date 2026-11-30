<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Text\Markdown;
use AtlasTorrent\Repositories\AnnouncementRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\NotificationService;

/**
 * Annonces officielles (FEATURES.md — Administration).
 *
 * Une annonce est écrite en Markdown, rendue une seule fois à la publication
 * et diffusée telle quelle ensuite. Publier, masquer, réactiver ou supprimer
 * laisse une trace dans le journal de modération.
 */
final class AnnouncementService
{
    public function __construct(
        private readonly AnnouncementRepository $announcements,
        private readonly UserRepository $users,
        private readonly NotificationService $notifications,
        private readonly ModerationLogService $log,
        private readonly Markdown $markdown,
        private readonly Config $config,
    ) {
    }

    /**
     * Annonces diffusées, pour l'accueil.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active(int $limit = 5): array
    {
        return $this->announcements->active($limit);
    }

    /**
     * Annonces actives paginées, pour la page publique « Actualités ».
     *
     * @return array{items: array<int, mixed>, page: int, pages: int, total: int}
     */
    public function activePage(int $page): array
    {
        $perPage = max(1, (int) $this->config->get('site.pagination.announcements', 15));
        $total = $this->announcements->countActive();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        return [
            'items' => $this->announcements->activePaginated($perPage, ($page - 1) * $perPage),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ];
    }

    /**
     * Toutes les annonces, pour la page de gestion.
     *
     * @return array{items: array<int, mixed>, page: int, pages: int, total: int}
     */
    public function list(int $page): array
    {
        $perPage = max(1, (int) $this->config->get('site.pagination.announcements', 15));
        $total = $this->announcements->countAll();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        return [
            'items' => $this->announcements->list($perPage, ($page - 1) * $perPage),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ];
    }

    /**
     * Publie une annonce et la diffuse.
     */
    public function publish(string $title, string $content, int $authorId): int
    {
        $title = trim($title);
        $content = trim($content);

        if ($title === '' || $content === '') {
            throw new ForbiddenException('Titre et contenu sont obligatoires.');
        }

        $announcementId = $this->announcements->create(
            $title,
            $content,
            $this->markdown->render($content),
            $authorId,
        );

        $this->log->record(
            $authorId,
            'announcement.published',
            'announcement',
            $announcementId,
            mb_substr($title, 0, 120),
        );

        $this->notifyMembers($title, $announcementId, $authorId);

        return $announcementId;
    }

    /**
     * Masque ou réactive une annonce.
     */
    public function setActive(int $id, bool $active, int $staffId): void
    {
        $announcement = $this->find($id);

        $this->announcements->setActive($id, $active);

        $this->log->record(
            $staffId,
            $active ? 'announcement.activated' : 'announcement.hidden',
            'announcement',
            $id,
            mb_substr($announcement['title'], 0, 120),
        );
    }

    public function delete(int $id, int $staffId): void
    {
        $announcement = $this->find($id);

        $this->announcements->delete($id);

        $this->log->record(
            $staffId,
            'announcement.deleted',
            'announcement',
            $id,
            mb_substr($announcement['title'], 0, 120),
        );
    }

    /**
     * Détail d'une annonce, ou rien si elle n'existe pas.
     *
     * @return array<string, mixed>
     */
    public function find(int $id): array
    {
        return $this->announcements->find($id) ?? throw new NotFoundException('Annonce introuvable.');
    }

    /**
     * Détail d'une annonce diffusée, pour la page publique.
     *
     * Une annonce masquée n'est plus visible : répondre 404 évite de laisser
     * une URL ouverte à ce que le staff a choisi de retirer de la vue.
     *
     * @return array<string, mixed>
     */
    public function findActive(int $id): array
    {
        $announcement = $this->find($id);

        if ((int) $announcement['is_active'] !== 1) {
            throw new NotFoundException('Annonce introuvable.');
        }

        return $announcement;
    }

    /**
     * Diffusion à tous les membres, l'auteur compris : une annonce officielle
     * est une communication du site, pas une conversation. La préférence
     * `notify.announcement` reste respectée par NotificationService — le clic
     * mène au post lui-même, plus à l'accueil.
     */
    private function notifyMembers(string $title, int $announcementId, int $authorId): void
    {
        foreach ($this->users->allIds() as $userId) {
            $this->notifications->notify(
                $userId,
                'announcement',
                $title,
                '/annonces/' . $announcementId,
                $authorId,
                'announcement',
                $announcementId,
                notifySelf: true,
            );
        }
    }
}
