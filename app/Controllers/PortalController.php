<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Response;
use App\Models\Notification;

/**
 * Base for pages inside the portal (student, teacher, admin, profile).
 * Renders with the portal layout, the signed-in user and the number of
 * notifications they have not read (the bell).
 */
abstract class PortalController extends Controller
{
    /**
     * @param string|null $active navigation key to highlight (null = derived from the URL)
     */
    protected function page(string $view, array $data = [], ?string $active = null, int $status = 200): Response
    {
        $user = Auth::user();

        return $this->view($view, $data + [
            'user'   => $user,
            'active' => $active,
            'unread' => $user !== null ? Notification::unreadCount((int) $user['id']) : 0,
        ], 'portal', $status);
    }

    /** The signed-in user (routes using this base are always behind 'auth'). */
    protected function user(): array
    {
        return Auth::user() ?? [];
    }
}
