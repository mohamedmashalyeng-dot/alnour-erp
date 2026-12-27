<?php

namespace App\Modules\Core\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Sends ENCRYPTED backup files to places that are not this server, so a hacked, wiped or suspended hosting
 * account cannot take the only copy with it. Plain files are never sent: callers pass a BackupVault file.
 *
 * Channels (config erp.backup.offsite): "telegram" (a private bot chat, ≤ 50 MB per file) and "mail".
 * Status of the last successful push is kept in storage/app/backups/.offsite.json for the health check.
 */
class OffsiteBackup
{
    public const TELEGRAM_LIMIT = 49_000_000;

    public const MAIL_LIMIT = 20_000_000;

    public function __construct(private BackupService $backups) {}

    /** @return list<string> channels that are switched on AND fully configured */
    public function channels(): array
    {
        $on = (array) config('erp.backup.offsite', []);
        $ready = [];
        if (in_array('telegram', $on, true) && config('erp.backup.telegram_token') && config('erp.backup.telegram_chat')) {
            $ready[] = 'telegram';
        }
        if (in_array('mail', $on, true) && config('erp.backup.mail_to')) {
            $ready[] = 'mail';
        }

        return $ready;
    }

    /**
     * Push one encrypted file to every configured channel.
     *
     * @return array<string, true|string> channel => true on success, or the error text
     */
    public function push(string $encryptedFile, string $caption): array
    {
        if (! str_ends_with($encryptedFile, '.enc')) {
            throw new RuntimeException('Refusing to send an unencrypted file off-site.');
        }
        $results = [];
        foreach ($this->channels() as $channel) {
            try {
                match ($channel) {
                    'telegram' => $this->telegram($encryptedFile, $caption),
                    'mail' => $this->mail($encryptedFile, $caption),
                };
                $results[$channel] = true;
            } catch (Throwable $e) {
                $results[$channel] = $this->scrub($e->getMessage());
            }
        }

        return $results;
    }

    public function markSuccess(array $channels, array $files): void
    {
        file_put_contents($this->statusPath(), json_encode([
            'at' => now()->toIso8601String(), 'channels' => array_values($channels), 'files' => array_values($files),
        ], JSON_UNESCAPED_SLASHES));
        @chmod($this->statusPath(), 0600);
    }

    /** @return array{at?:string, channels?:list<string>, files?:list<string>} */
    public function lastSuccess(): array
    {
        $p = $this->statusPath();

        return is_file($p) ? (json_decode((string) file_get_contents($p), true) ?: []) : [];
    }

    private function statusPath(): string
    {
        return $this->backups->directory().'/.offsite.json';
    }

    private function telegram(string $file, string $caption): void
    {
        if (filesize($file) > self::TELEGRAM_LIMIT) {
            throw new RuntimeException('File is larger than the Telegram limit (50 MB).');
        }
        $res = Http::timeout(180)->retry(2, 2000, throw: false)
            ->attach('document', fopen($file, 'rb'), basename($file))
            ->post('https://api.telegram.org/bot'.config('erp.backup.telegram_token').'/sendDocument', [
                'chat_id' => config('erp.backup.telegram_chat'),
                'caption' => mb_substr($caption, 0, 200),
                'disable_notification' => 'true',
            ]);
        if (! $res->successful() || ! ($res->json('ok') ?? false)) {
            throw new RuntimeException('Telegram rejected the upload (HTTP '.$res->status().'): '.mb_substr((string) $res->json('description'), 0, 120));
        }
    }

    private function mail(string $file, string $caption): void
    {
        if (filesize($file) > self::MAIL_LIMIT) {
            throw new RuntimeException('File is larger than the e-mail limit (20 MB).');
        }
        Mail::raw($caption."\n\nEncrypted backup. Decrypt it with: php artisan erp:backup-decrypt ".basename($file), function ($m) use ($file, $caption) {
            $m->to((string) config('erp.backup.mail_to'))->subject('[ERP backup] '.mb_substr($caption, 0, 80))->attach($file);
        });
    }

    /** Never let the bot token or the passphrase reach a log file through an exception message. */
    private function scrub(string $message): string
    {
        foreach ([config('erp.backup.telegram_token'), config('erp.backup.passphrase')] as $secret) {
            if (is_string($secret) && $secret !== '') {
                $message = str_replace($secret, '[hidden]', $message);
            }
        }

        return mb_substr($message, 0, 300);
    }
}
