<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Response;
use App\Models\Diagnostics;
use Throwable;

/**
 * GET /cron: the call an outside scheduler makes (T29), behind the
 * X-Cron-Secret header (Middleware\CronSecret). Each call wakes the free
 * Render service and asks the database one question, so Aiven sees the
 * free database in use and does not power it off. It changes nothing.
 *
 * When the database cannot be reached it answers 503, so the scheduler's
 * e-mail for a failed run says it is time to power the database on.
 */
final class CronController extends Controller
{
    public function ping(): Response
    {
        $started = microtime(true);
        try {
            Diagnostics::ping();
        } catch (Throwable $e) {
            Logger::warning('Cron: the database cannot be reached', ['error' => $e::class, 'message' => $e->getMessage()]);

            return Response::json(['ok' => false, 'database' => 'unreachable'], 503)->withHeader('Retry-After', '120');
        }

        return Response::json(['ok' => true, 'database' => 'ok', 'ms' => (int) round((microtime(true) - $started) * 1000)]);
    }
}
