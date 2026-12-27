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
//
// Every task runs INSIDE the scheduler's own PHP process (Schedule::call + Artisan::call), never as
// Schedule::command(), which starts a child process through proc_open(); Hostinger disables proc_open, so
// those tasks never ran (and logged "The Process class relies on proc_open" on every tick).
$runArtisan = function (string $command, array $arguments = []): void {
    if (Artisan::call($command, $arguments) !== 0) {
        throw new RuntimeException("$command failed: ".trim(Artisan::output()));
    }
};
$backupArguments = ['--files' => true] + (config('erp.backup.offsite') ? ['--offsite' => true] : []);

Schedule::call(fn () => $runArtisan('imports:run', ['--seconds' => 50]))->name('imports:run')->everyMinute()->withoutOverlapping();

// Nightly verified backup (keeps BACKUP_KEEP, default 30) with private uploads. When an off-site channel is
// configured the same run encrypts it and sends it away from this server. Failures are logged.
Schedule::call(fn () => $runArtisan('erp:backup', $backupArguments))->name('erp:backup')->dailyAt('01:30')->withoutOverlapping();
// Catch-up: a daily task only fires if a scheduler tick lands in its exact minute. When the host cron is missing
// (or the server was down at 01:30) the fallback scheduler may never hit that minute, so make the backup
// whenever the newest one is more than 25 hours old. With a working cron this never triggers.
Schedule::call(fn () => $runArtisan('erp:backup', $backupArguments))->name('erp:backup-catch-up')
    ->everyThirtyMinutes()
    ->when(fn () => (app(\App\Modules\Core\Services\BackupService::class)->latest()['age_hours'] ?? 999) > 25)
    ->withoutOverlapping();
Schedule::call(fn () => $runArtisan('erp:integrity'))->name('erp:integrity')->dailyAt('02:15');
Schedule::call(fn () => $runArtisan('erp:prune-cache'))->name('erp:prune-cache')->dailyAt('03:00');
