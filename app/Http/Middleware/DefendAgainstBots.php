<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * First line of defence against scanners and scrapers. Runs before the session starts, so a hostile or
 * useless request never creates a session row or touches the database.
 *
 *  1. Attack tools and resource-hungry SEO crawlers are refused by User-Agent.
 *  2. Probes for files that do not exist here (wp-login.php, .env, phpmyadmin, …) get a plain 404 and count
 *     as strikes; an IP that collects STRIKES inside WINDOW is banned for BAN_SECONDS.
 *  3. Legitimate search-engine crawlers get a throw-away (array) session instead of a database row.
 *
 * Counters live in the file cache store (not the database) so the defence adds no database load.
 * The ban list is advisory per IP; the real client IP comes from Request::ip() (trusted-proxy aware).
 */
class DefendAgainstBots
{
    public const STRIKES = 4;

    public const WINDOW = 600;

    public const BAN_SECONDS = 7200;

    /** Offensive security tools and scrapers that have no business here. */
    private const BAD_AGENTS = '~(sqlmap|nikto|nmap|masscan|acunetix|nessus|openvas|wpscan|dirbuster|gobuster|feroxbuster|nuclei|zgrab|havij|netsparker|whatweb|hydra|jaeles|arachni|burpcollaborator|libwww-perl|ahrefsbot|semrushbot|mj12bot|dotbot|petalbot|bytespider|dataforseobot|blexbot|serpstatbot|megaindex|zoominfobot|seokicks|barkrowler)~i';

    /** Well-behaved crawlers: served normally but never given a persistent session. */
    private const GOOD_BOTS = '~(googlebot|bingbot|duckduckbot|yandexbot|applebot|facebookexternalhit|twitterbot|whatsapp|telegrambot|linkedinbot|slurp|baiduspider)~i';

    /** Paths that only scanners request on this application. */
    private const PROBES = '~(^|/)(wp-[a-z0-9_-]+(\.php)?|xmlrpc\.php|wlwmanifest\.xml|phpmyadmin|pma|myadmin|adminer|dbadmin|cgi-bin|boaform|actuator|solr|jenkins|manager/html|vendor/phpunit|eval-stdin\.php|\.git|\.svn|\.hg|\.env[^/]*|\.aws|\.ssh|\.DS_Store|config\.(php|json|yml|yaml|bak)|composer\.(json|lock)|package(-lock)?\.json|artisan|id_rsa|backup[^/]*\.(sql|zip|gz|tar)|dump\.sql|database\.sql|shell\.php|c99\.php|r57\.php|webshell|setup\.php|install\.php|server-status|telescope|horizon|_ignition|_profiler)(/|$|\?)~i';

    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();
        $agent = (string) $request->userAgent();

        if ($this->banned($ip)) {
            return $this->refuse(429);
        }

        if ($agent !== '' && preg_match(self::BAD_AGENTS, $agent)) {
            $this->strike($ip, 'bad-agent', $request);

            return $this->refuse(403);
        }

        // A browser always sends a User-Agent; a state-changing request without one is a script.
        if ($agent === '' && ! $request->isMethodSafe()) {
            $this->strike($ip, 'no-agent', $request);

            return $this->refuse(403);
        }

        $path = '/'.ltrim($request->path(), '/');
        if (preg_match(self::PROBES, $path)) {
            $this->strike($ip, 'probe', $request);

            return $this->refuse(404);
        }

        if ($agent !== '' && preg_match(self::GOOD_BOTS, $agent)) {
            config(['session.driver' => 'array']);
        }

        return $next($request);
    }

    private function store(): Repository
    {
        return Cache::store((string) config('erp.security.cache_store', 'file'));
    }

    private function banned(string $ip): bool
    {
        return $ip !== '' && $this->store()->has('bot-ban:'.$ip);
    }

    private function strike(string $ip, string $why, Request $request): void
    {
        if ($ip === '') {
            return;
        }
        $key = 'bot-strikes:'.$ip;
        $store = $this->store();
        $store->add($key, 0, self::WINDOW);
        $count = (int) $store->increment($key);

        if ($count >= self::STRIKES && $store->add('bot-ban:'.$ip, 1, self::BAN_SECONDS)) {
            Log::warning('Bot defence: IP banned', ['ip' => $ip, 'reason' => $why, 'path' => substr($request->path(), 0, 120), 'strikes' => $count]);
        }
    }

    private function refuse(int $status): Response
    {
        return response('', $status, ['Cache-Control' => 'no-store', 'Connection' => 'close']);
    }
}
