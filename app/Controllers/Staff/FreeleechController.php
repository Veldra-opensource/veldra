<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Services\FreeleechService;

/**
 * Pilotage du freeleech global.
 *
 * Ces réglages existaient déjà dans les paramètres du site, mais éparpillés en
 * quatre champs bruts au milieu de tout le reste : « Freeleech global actif »,
 * « Raison », « Fin », « Jour hebdomadaire ». Décider d'un freeleech est un
 * geste d'exploitation — on l'ouvre pour un week-end, on le referme — pas un
 * réglage de configuration : il mérite son écran, avec l'état courant en tête.
 */
final class FreeleechController extends Controller
{
    /** Jours de la semaine, indexés comme le format `N` de PHP. */
    public const WEEKDAYS = [
        1 => 'Lundi',
        2 => 'Mardi',
        3 => 'Mercredi',
        4 => 'Jeudi',
        5 => 'Vendredi',
        6 => 'Samedi',
        7 => 'Dimanche',
    ];

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly FreeleechService $freeleech,
        private readonly SettingRepository $settings,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('staff.freeleech', [
            'title' => 'Freeleech',
            'active' => 'staff-freeleech',
            'state' => $this->freeleech->eventState(),
            'enCours' => $this->freeleech->isActive(),
            'raison' => (string) ($this->settings->value('torrent.freeleech_reason') ?? ''),
            'hebdo' => $this->settings->boolean('torrent.freeleech_weekly'),
            'weekdays' => self::WEEKDAYS,
        ]);
    }

    public function update(Request $request): Response
    {
        $this->freeleech->apply(
            $request->string('active') === '1',
            (string) $request->string('reason'),
            (string) $request->string('until'),
            $request->string('weekly') === '1',
            (int) ($request->integer('weekday', 3) ?? 3),
        );

        $this->flash('success', $this->freeleech->isActive()
            ? 'Freeleech en cours. Les téléchargements ne comptent plus dans le ratio.'
            : 'Freeleech mis à jour.');

        return $this->redirect('/moderation/freeleech');
    }
}
