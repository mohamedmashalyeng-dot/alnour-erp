<?php

namespace App\Http\Middleware;

use App\Modules\Core\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages of a switched-off feature (see Features) answer 404 as if they did not exist. */
class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Features::routeEnabled($request->route()?->getName()), 404);

        return $next($request);
    }
}
