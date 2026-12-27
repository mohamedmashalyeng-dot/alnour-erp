<?php

namespace App\Console\Commands;

use App\Modules\Core\Services\BackupService;
use App\Modules\Core\Services\BackupVault;
use App\Modules\Core\Services\OffsiteBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ErpBackup extends Command
{
    protected $signature = 'erp:backup
        {--files : Also archive private uploads (attachments, prescriptions)}
        {--keep= : Number of backups to keep (default: BACKUP_KEEP, 30)}
        {--offsite : Encrypt the backup and send it to the configured off-site channels (Telegram / e-mail)}';

    protected $description = 'Create a verified, portable database backup in storage/app/backups (works without mysqldump), optionally encrypted and sent off-site.';

    public function handle(BackupService $backups, BackupVault $vault, OffsiteBackup $offsite): int
    {
        try {
            $r = $backups->backup(withFiles: (bool) $this->option('files'));
        } catch (Throwable $e) {
            Log::error('erp:backup failed', ['error' => $e->getMessage()]);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
        $keep = $this->option('keep') !== null ? (int) $this->option('keep') : (int) config('erp.backup.keep', 30);
        $deleted = $backups->prune(max(1, $keep));
        $this->info('Backup written: '.$r['path']);
        $this->line('SHA-256: '.$r['checksum']);
        $this->line(sprintf('%d tables, %d rows, %s KB', count($r['tables']), array_sum($r['tables']), number_format($r['bytes'] / 1024, 1)));
        if (isset($r['files'])) {
            $this->line('Files archive: '.$r['files']);
        }
        if ($deleted) {
            $this->line("Pruned $deleted old backup(s).");
        }
        Log::info('erp:backup ok', ['path' => basename($r['path']), 'rows' => array_sum($r['tables'])]);

        if ($this->option('offsite')) {
            return $this->sendOffsite($r, $vault, $offsite);
        }

        return self::SUCCESS;
    }

    private function sendOffsite(array $r, BackupVault $vault, OffsiteBackup $offsite): int
    {
        $channels = $offsite->channels();
        if (! $channels) {
            $this->error('Off-site copy requested but no channel is configured (BACKUP_OFFSITE, BACKUP_TELEGRAM_TOKEN/CHAT or BACKUP_MAIL_TO).');
            Log::error('erp:backup offsite: no channel configured');

            return self::FAILURE;
        }
        $passphrase = (string) config('erp.backup.passphrase');
        $tmp = [];
        $failed = false;
        $sent = [];
        try {
            $candidates = [$r['path']];
            if (isset($r['files']) && filesize($r['files']) > 1024) { // an empty archive is 22 bytes of headers
                $candidates[] = $r['files'];
            }
            foreach ($candidates as $plain) {
                $enc = $plain.'.enc';
                $tmp[] = $enc;
                $vault->encrypt($plain, $enc, $passphrase);
                $res = $offsite->push($enc, basename($plain).' · '.now()->format('Y-m-d H:i'));
                foreach ($res as $channel => $outcome) {
                    if ($outcome === true) {
                        $this->info("Off-site: ".basename($enc)." sent via $channel");
                    } else {
                        $failed = true;
                        $this->error("Off-site: $channel failed: $outcome");
                        Log::error('erp:backup offsite failed', ['channel' => $channel, 'error' => $outcome]);
                    }
                }
                if (! in_array(false, array_map(fn ($o) => $o === true, $res), true)) {
                    $sent[] = basename($plain);
                }
            }
        } catch (Throwable $e) {
            $failed = true;
            $this->error('Off-site step failed: '.$e->getMessage());
            Log::error('erp:backup offsite failed', ['error' => $e->getMessage()]);
        } finally {
            foreach ($tmp as $f) {
                if (is_file($f)) {
                    unlink($f);
                }
            }
        }
        if (! $failed) {
            $offsite->markSuccess($channels, $sent);
            Log::info('erp:backup offsite ok', ['channels' => $channels]);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
