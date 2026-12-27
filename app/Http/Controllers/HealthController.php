<?php

namespace App\Http\Controllers;

use App\Modules\Core\Services\BackupService;
use App\Modules\Core\Services\OffsiteBackup;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Dead-man's switch for backups. A cron that silently stopped is the usual way backups die; an external
 * monitor that polls this URL turns that into an alert (e-mail/SMS/Telegram from the monitor itself).
 * Exposes no business data: only ages and a yes/no per check.
 */
class HealthController extends Controller
{
    public function backup(string $token, BackupService $backups, OffsiteBackup $offsite): JsonResponse
    {
        $expected = (string) config('erp.security.health_token');
        abort_if($expected === '' || ! hash_equals($expected, $token), 404);

        $max = max(1, (int) config('erp.backup.max_age_hours', 30));
        $problems = [];

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $problems[] = 'database-unreachable';
        }

        $latest = $backups->latest();
        if (! $latest) {
            $problems[] = 'no-backup';
        } elseif ($latest['age_hours'] > $max) {
            $problems[] = 'backup-stale';
        }

        $offsiteAge = null;
        if (config('erp.backup.offsite')) {
            $last = $offsite->lastSuccess();
            $offsiteAge = isset($last['at']) ? round((time() - strtotime($last['at'])) / 3600, 1) : null;
            if ($offsiteAge === null || $offsiteAge > $max) {
                $problems[] = 'offsite-stale';
            }
        }

        return response()->json([
            'ok' => $problems === [],
            'problems' => $problems,
            'backup_age_hours' => $latest['age_hours'] ?? null,
            'offsite_age_hours' => $offsiteAge,
        ], $problems === [] ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}
