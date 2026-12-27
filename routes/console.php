<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete expired rate-limit / bot-ban files (one tiny file per visitor IP) so scanners cannot fill the disk.
Artisan::command('erp:prune-cache', function () {
    $dir = storage_path('framework/cache/data');
    $n = 0;
    if (is_dir($dir)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && $f->getBasename() !== '.gitignore' && $f->getMTime() < time() - 86400) {
                @unlink($f->getPathname());
                $n++;
            }
        }
    }
    $this->info("Removed $n stale cache file(s).");
})->purpose('Remove cache files older than a day');

// Shared hosting: one cron entry runs `php artisan schedule:run` every minute.
Schedule::command('imports:run --seconds=50')->everyMinute()->withoutOverlapping();

// Nightly verified backup (keeps BACKUP_KEEP, default 30) with private uploads. When an off-site channel is
// configured the same run encrypts it and sends it away from this server. Failures are logged.
Schedule::command('erp:backup --files'.(config('erp.backup.offsite') ? ' --offsite' : ''))->dailyAt('01:30')->withoutOverlapping();
Schedule::command('erp:integrity')->dailyAt('02:15');
Schedule::command('erp:prune-cache')->dailyAt('03:00');
