<?php

namespace App\Console\Commands;

use App\Modules\Core\Services\BackupVault;
use Illuminate\Console\Command;
use Throwable;

class ErpBackupDecrypt extends Command
{
    protected $signature = 'erp:backup-decrypt {file : An *.enc backup received off-site} {--out= : Where to write the decrypted file (default: next to it)}';

    protected $description = 'Decrypt an off-site backup with BACKUP_PASSPHRASE so erp:restore can read it.';

    public function handle(BackupVault $vault): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: $file");

            return self::FAILURE;
        }
        $passphrase = (string) config('erp.backup.passphrase');
        if ($passphrase === '') {
            $passphrase = (string) $this->secret('Backup passphrase');
        }
        $out = (string) ($this->option('out') ?: preg_replace('/\.enc$/', '', $file));
        if ($out === $file) {
            $out .= '.dec';
        }
        try {
            $vault->decrypt($file, $out, $passphrase);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        // The stream is authenticated, so the checksum written here only lets erp:restore recognise the file.
        file_put_contents($out.'.sha256', hash_file('sha256', $out).'  '.basename($out)."\n");
        $this->info("Decrypted: $out");
        $this->line('Next: php artisan erp:restore "'.$out.'" --verify-only');

        return self::SUCCESS;
    }
}
