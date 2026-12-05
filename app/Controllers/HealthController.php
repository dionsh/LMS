<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;

/**
 * GET /gjendja: the health check Render calls every few seconds (T26).
 *
 * It answers "ok" while Apache and PHP answer, and never asks the database.
 * A health check on Ballina failed whenever the database was away (Aiven
 * powers off a free service it finds idle), and Render then held every
 * visitor's request until it gave up: the site seemed not to open at all.
 * Now Render keeps the site reachable, and a visitor sees at once that the
 * platform is temporarily unavailable (ErrorHandler, 503).
 */
final class HealthController extends Controller
{
    public function show(): Response
    {
        return Response::text('ok');
    }
}
