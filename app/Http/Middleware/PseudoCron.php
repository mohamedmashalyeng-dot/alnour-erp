<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Fallback scheduler for hosts whose cron entry is missing or broken (the usual reason nightly backups
 * silently never run). After the response has been sent, at most once a minute, one visitor's request runs
 * `schedule:run`. Disabled unless ERP_PSEUDO_CRON=true.
 */
class PseudoCron
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('erp.security.pseudo_cron')) {
            return;
        }
        // Keep this lock on the file store: it must not cost a database write per request.
        if (! Cache::store((string) config('erp.security.cache_store', 'file'))->add('pseudo-cron:lock', 1, 55)) {
            return;
        }
        try {
            ignore_user_abort(true);
            Artisan::call('schedule:run');
        } catch (Throwable $e) {
            Log::error('Pseudo-cron failed', ['error' => $e->getMessage()]);
        }
    }
}
