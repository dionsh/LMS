<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Response;
use App\Services\Assistant\Assistant;
use App\Support\Clock;

/**
 * Asistenti (T25): the questions the small panel in the corner of every page
 * sends (public/assets/js/assistant.js). Open to visitors too; what each one
 * may learn is decided by Context. Answers are JSON for the panel's script.
 * Both routes are POST, so the router checks the form's token.
 */
final class AssistantController extends Controller
{
    /** POST /asistenti — one question: {"reply": "…"} or {"error": "…"}. */
    public function ask(): Response
    {
        if (!Assistant::enabled()) {
            return Response::json(['error' => 'Asistenti nuk është i disponueshëm.'], 404);
        }

        set_time_limit(90);
        $result = Assistant::ask($this->request->string('question'), Auth::user(), $this->request->ip(), Clock::now());
        $status = $result['status'];
        unset($result['status']);

        return Response::json($result, $status);
    }

    /** POST /asistenti/rifillo — a new conversation. */
    public function restart(): Response
    {
        Assistant::restart();

        return Response::json(['restarted' => true]);
    }
}
