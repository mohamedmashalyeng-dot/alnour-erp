<?php

namespace App\Modules\Core\Services;

use RuntimeException;

/**
 * Authenticated encryption for backup files that leave the server (libsodium, no extra packages).
 *
 * File layout:  "ERPENC1\n" | salt (16) | secretstream header (24) | { u32 length | ciphertext } …
 * The key is derived from a passphrase with Argon2id. Data is cut into 1 MiB chunks, each authenticated, and
 * the last one is tagged FINAL, so a truncated, reordered or modified file is rejected instead of half-restored.
 *
 * Whoever holds the file but not the passphrase (Telegram, a mailbox, a stolen disk) learns nothing from it.
 * Keep BACKUP_PASSPHRASE in a password manager, apart from the backups: without it they cannot be opened.
 */
class BackupVault
{
    public const MAGIC = "ERPENC1\n";

    public const CHUNK = 1_048_576;

    public const MIN_PASSPHRASE = 16;

    public static function available(): bool
    {
        return function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push') && function_exists('sodium_crypto_pwhash');
    }

    public function encrypt(string $source, string $target, string $passphrase): string
    {
        $this->guard($passphrase);
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException('Cannot open files for encryption.');
        }
        @chmod($target, 0600);

        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $key = $this->key($passphrase, $salt);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        sodium_memzero($key);
        fwrite($out, self::MAGIC.$salt.$header);

        $buffer = fread($in, self::CHUNK);
        while ($buffer !== false) {
            $next = fread($in, self::CHUNK);
            $last = $next === false || $next === '';
            $cipher = sodium_crypto_secretstream_xchacha20poly1305_push(
                $state, (string) $buffer, '', $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE,
            );
            fwrite($out, pack('N', strlen($cipher)).$cipher);
            if ($last) {
                break;
            }
            $buffer = $next;
        }
        fclose($in);
        fclose($out);

        return $target;
    }

    public function decrypt(string $source, string $target, string $passphrase): string
    {
        $this->guard($passphrase);
        $in = fopen($source, 'rb');
        if (! $in) {
            throw new RuntimeException("Cannot read $source");
        }
        $head = fread($in, strlen(self::MAGIC) + SODIUM_CRYPTO_PWHASH_SALTBYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        if (! is_string($head) || ! str_starts_with($head, self::MAGIC)) {
            throw new RuntimeException('Not an encrypted ERP backup.');
        }
        $salt = substr($head, strlen(self::MAGIC), SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $streamHeader = substr($head, strlen(self::MAGIC) + SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $key = $this->key($passphrase, $salt);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($streamHeader, $key);
        sodium_memzero($key);

        $tmp = $target.'.part';
        $out = fopen($tmp, 'wb');
        @chmod($tmp, 0600);
        $final = false;
        try {
            while (! feof($in)) {
                $len = fread($in, 4);
                if ($len === false || $len === '') {
                    break;
                }
                if (strlen($len) !== 4) {
                    throw new RuntimeException('The encrypted backup is truncated.');
                }
                $size = unpack('N', $len)[1];
                if ($size < 17 || $size > self::CHUNK + 64) {
                    throw new RuntimeException('The encrypted backup is damaged.');
                }
                $cipher = stream_get_contents($in, $size);
                if (! is_string($cipher) || strlen($cipher) !== $size) {
                    throw new RuntimeException('The encrypted backup is truncated.');
                }
                $res = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher);
                if ($res === false) {
                    throw new RuntimeException('Wrong passphrase, or the backup was modified.');
                }
                [$plain, $tag] = $res;
                fwrite($out, $plain);
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    $final = true;
                    break;
                }
            }
            if (! $final) {
                throw new RuntimeException('The encrypted backup is incomplete.');
            }
        } catch (\Throwable $e) {
            fclose($in);
            fclose($out);
            @unlink($tmp);
            throw $e;
        }
        fclose($in);
        fclose($out);
        rename($tmp, $target);

        return $target;
    }

    private function guard(string $passphrase): void
    {
        if (! self::available()) {
            throw new RuntimeException('The PHP sodium extension is required for encrypted backups.');
        }
        if (mb_strlen($passphrase) < self::MIN_PASSPHRASE) {
            throw new RuntimeException('BACKUP_PASSPHRASE must be at least '.self::MIN_PASSPHRASE.' characters long (use a long random phrase).');
        }
    }

    private function key(string $passphrase, string $salt): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, $passphrase, $salt,
            SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );
    }
}
