<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\PromotionService;
use Closure;

/**
 * Exige le droit de publier un torrent.
 *
 * Le droit ouvre la page, pas la mise en ligne : sans `torrent.publish_direct`,
 * la publication part en file de validation.
 *
 * Un nouveau membre ne l'a pas encore : le palier « member » (voir
 * PromotionService::LADDER) l'accorde après 2 jours d'ancienneté. Sans ça,
 * le refus générique « Accès refusé » laisse croire à un blocage définitif
 * ou à un bug ; on explique donc ce qui manque encore.
 */
final class RequireTorrentUpload extends RequirePermission
{
    /** Doit rester aligné avec le palier « member » de PromotionService::LADDER. */
    private const ANCIENNETE_REQUISE_JOURS = 2;

    public function __construct(
        AuthService $auth,
        PermissionService $permissions,
        SessionStore $session,
        private readonly PromotionService $promotion,
    ) {
        parent::__construct($auth, $permissions, $session);
    }

    protected function permission(): string
    {
        return 'torrent.upload';
    }

    public function handle(Request $request, Closure $next): Response
    {
        $userId = $this->auth->id();
        if (!$this->permissions->has($userId, $this->permission())) {
            if ($userId !== null && $request->isMethod('GET') && $request->path() === '/upload') {
                $this->promotion->evaluate($userId);
            }

            if ($this->permissions->has($userId, $this->permission())) {
                return parent::handle($request, $next);
            }

            // Le code « 403 » n'ajoute rien à un message qui explique déjà
            // une situation temporaire ; il le ferait plutôt paraître
            // définitif ou technique.
            throw new ForbiddenException($this->messageAttente(), hideStatus: true);
        }

        return parent::handle($request, $next);
    }

    /**
     * Explique ce qu'il manque encore avant de pouvoir publier un torrent.
     */
    private function messageAttente(): string
    {
        $user = $this->auth->user();

        if ($user === null) {
            return 'Accès refusé.';
        }

        $joursRestants = max(0, self::ANCIENNETE_REQUISE_JOURS - $user->seniorityDays());

        if ($joursRestants === 0) {
            return 'Votre compte n’a pas actuellement l’autorisation de publier des torrents.';
        }

        $manque = $joursRestants === 1
            ? 'encore 1 jour d\'ancienneté'
            : sprintf('encore %d jours d\'ancienneté', $joursRestants);

        return sprintf(
            'La publication de torrents est réservée aux membres confirmés. '
            . 'Il vous manque %s avant de pouvoir uploader.',
            $manque,
        );
    }
}
