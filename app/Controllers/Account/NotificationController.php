<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\Notification;
use App\Policies\NotificationPolicy;
use App\Support\Paginator;

/**
 * /lajmerimet — the bell: every signed-in user's notifications, newest
 * first. Opening one marks it as read and leads to what it is about; all can
 * be marked as read at once. Reading the list changes nothing (GET).
 */
final class NotificationController extends PortalController
{
    private const PER_PAGE = 20;

    /** GET /lajmerimet?faqja= */
    public function index(): Response
    {
        $userId = (int) Auth::id();
        $paginator = Paginator::fromRequest($this->request, Notification::countForUser($userId), self::PER_PAGE);

        return $this->page('account/notifications', [
            'title'         => 'Lajmërimet',
            'notifications' => Notification::forUser($userId, $paginator->perPage, $paginator->offset()),
            'paginator'     => $paginator,
        ], 'notifications');
    }

    /** POST /lajmerimet/{id} — open one: marked as read, then its page */
    public function open(int $id): Response
    {
        $notification = Notification::find($id);
        NotificationPolicy::authorize(NotificationPolicy::owns($this->user(), $notification));
        Notification::markRead($id);

        return redirect(self::target($notification['url']));
    }

    /** POST /lajmerimet/lexuar — all of them as read */
    public function readAll(): Response
    {
        $count = Notification::markAllRead((int) Auth::id());
        Session::flash('success', $count === 0
            ? 'Nuk kishit lajmërime të palexuara.'
            : ($count === 1 ? '1 lajmërim u shënua si i lexuar.' : $count . ' lajmërime u shënuan si të lexuara.'));

        return redirect('/lajmerimet');
    }

    /**
     * Where a notification leads: its own path inside the application, never
     * another site ("//…", "https://…"); without one, back to the list.
     */
    private static function target(?string $url): string
    {
        return $url !== null && preg_match('~^/(?![/\\\\])[^\s\\\\]*$~', $url) === 1 ? $url : '/lajmerimet';
    }
}
