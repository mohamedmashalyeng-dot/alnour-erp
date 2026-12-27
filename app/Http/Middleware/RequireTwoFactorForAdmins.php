<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When ERP_REQUIRE_2FA=true, administrators without two-factor authentication can reach nothing except the
 * page where they set it up (and sign out). Turn the switch on only after every admin has enrolled.
 */
class RequireTwoFactorForAdmins
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('erp.security.require_2fa_for_admins')) {
            return $next($request);
        }
        $user = $request->user();
        if (! $user || $user->hasTwoFactor() || ! $user->hasAnyRole(['super-admin', 'admin'])) {
            return $next($request);
        }
        if ($request->routeIs('account.security', 'logout', 'locale')) {
            return $next($request);
        }
        // The setup page itself talks to the server through Livewire; let those calls through (same page only).
        if ($request->hasHeader('X-Livewire') && parse_url((string) $request->headers->get('referer'), PHP_URL_PATH) === parse_url(route('account.security', [], false), PHP_URL_PATH)) {
            return $next($request);
        }
        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            abort(403, __('Turn on two-factor authentication first.'));
        }

        return redirect()->route('account.security');
    }
}
