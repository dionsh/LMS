<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;

/**
 * Guards GET /cron, the call an outside scheduler (cron-job.org) makes to
 * keep the hosted copy awake (T29), as EnergyFlow's CronAuth does: the
 * request must carry the header X-Cron-Secret with the value of CRON_SECRET.
 * No secret, or one shorter than 16 characters, refuses every call, and the
 * comparison takes the same time whatever is sent.
 */
final class CronSecret implements Middleware
{
    private const MIN_LENGTH = 16;

    public function handle(Request $request, string ...$arguments): ?Response
    {
        $expected = (string) Config::get('cron.secret', '');
        $given = (string) $request->header('X-Cron-Secret');

        if (strlen($expected) < self::MIN_LENGTH || !hash_equals($expected, $given)) {
            return Response::json(['ok' => false, 'error' => 'X-Cron-Secret mungon ose nuk përputhet.'], 403);
        }

        return null;
    }
}
