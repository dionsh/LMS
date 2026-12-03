<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\ContactMessage;
use App\Support\Clock;
use App\Support\Paginator;

/**
 * /admin/mesazhet — the messages sent through the public site's contact form:
 * the new ones first, found by a word; opening one marks it as read (a POST,
 * as nothing changes on GET), it can be marked as unread again, answered by
 * e-mail, or deleted (logged).
 */
final class MessageController extends AdminController
{
    /** GET /admin/mesazhet?lista=te-palexuara&q=&faqja= */
    public function index(): Response
    {
        $filters = [
            'q'      => mb_substr($this->request->param('q'), 0, 100),
            'unread' => $this->request->param('lista') === 'te-palexuara',
        ];
        $paginator = Paginator::fromRequest($this->request, ContactMessage::countSearch($filters), 20);

        return $this->page('admin/messages', [
            'title'     => 'Mesazhet',
            'messages'  => ContactMessage::search($filters, $paginator->perPage, $paginator->offset()),
            'paginator' => $paginator,
            'filters'   => $filters,
            'unread'    => ContactMessage::countUnread(),
            'all'       => ContactMessage::countSearch(['q' => '', 'unread' => false]),
            'query'     => array_filter(['q' => $filters['q'], 'lista' => $filters['unread'] ? 'te-palexuara' : null]),
            'now'       => Clock::now(),
        ], 'messages');
    }

    /** POST /admin/mesazhet/{id}/hap — marked as read, then its page */
    public function open(int $id): Response
    {
        $message = $this->findOrFail($id);
        ContactMessage::markRead((int) $message['id']);

        return redirect('/admin/mesazhet/' . $id);
    }

    /** GET /admin/mesazhet/{id} */
    public function show(int $id): Response
    {
        $message = $this->findOrFail($id);

        return $this->page('admin/message', [
            'title'   => $message['subject'],
            'message' => $message,
        ], 'messages');
    }

    /** POST /admin/mesazhet/{id}/palexuar — back among the new ones */
    public function unread(int $id): Response
    {
        ContactMessage::markUnread((int) $this->findOrFail($id)['id']);
        Session::flash('success', 'Mesazhi u shënua si i palexuar.');

        return redirect('/admin/mesazhet');
    }

    /** POST /admin/mesazhet/{id}/fshij */
    public function destroy(int $id): Response
    {
        $message = $this->findOrFail($id);
        ContactMessage::delete((int) $message['id']);
        ActivityLog::record((int) Auth::id(), 'contact.deleted', mb_substr('Fshiu mesazhin “' . $message['subject'] . '” nga ' . $message['name'] . '.', 0, 255), 'contact_message', (int) $message['id']);
        Session::flash('success', 'Mesazhi u fshi.');

        return redirect('/admin/mesazhet');
    }

    private function findOrFail(int $id): array
    {
        return ContactMessage::find($id) ?? throw new HttpException(404);
    }
}
