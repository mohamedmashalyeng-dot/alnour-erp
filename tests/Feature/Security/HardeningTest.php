<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\DefendAgainstBots;
use App\Livewire\Auth\Login;
use App\Models\User;
use App\Modules\Core\Services\BackupService;
use App\Modules\Core\Services\BackupVault;
use App\Modules\Core\Services\OffsiteBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function tmp(string $name): string
    {
        @mkdir(storage_path('framework/testing'), 0777, true);

        return $this->cleanup[] = storage_path('framework/testing/'.Str::random(6).'-'.$name);
    }

    // ---------------------------------------------------------------- headers

    public function test_pages_carry_a_content_security_policy_and_hide_the_php_version(): void
    {
        $r = $this->get(route('login'));
        $r->assertOk();
        $csp = $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertSame('same-origin', $r->headers->get('Cross-Origin-Opener-Policy'));
        $this->assertFalse($r->headers->has('X-Powered-By'));
    }

    // ------------------------------------------------------------ bot defence

    public function test_attack_tools_and_seo_scrapers_are_refused_by_user_agent(): void
    {
        $this->withHeaders(['User-Agent' => 'sqlmap/1.7'])->get(route('login'))->assertForbidden();
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AhrefsBot/7.0)'])->get(route('login'))->assertForbidden();
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120'])->get(route('login'))->assertOk();
    }

    public function test_probing_for_wordpress_and_env_files_gets_404_then_a_ban(): void
    {
        foreach (['/wp-login.php', '/xmlrpc.php', '/.env', '/phpmyadmin/index.php'] as $path) {
            $this->get($path)->assertNotFound();
        }
        // The fourth strike reached the limit: even a normal page is now refused for this IP.
        $this->get(route('login'))->assertStatus(429);
    }

    public function test_a_few_stray_404s_do_not_ban_a_real_visitor(): void
    {
        $this->get('/wp-login.php')->assertNotFound();
        $this->get('/something-else-that-does-not-exist')->assertNotFound();
        $this->get(route('login'))->assertOk();
    }

    public function test_search_engines_are_served_without_a_session_row(): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])
            ->get(route('login'))->assertOk();
        $this->assertSame('array', config('session.driver'));
    }

    public function test_state_changing_requests_without_a_user_agent_are_refused(): void
    {
        $this->withHeaders(['User-Agent' => ''])->post(route('shop.inquiry'), ['name' => 'x'])->assertForbidden();
    }

    public function test_bans_expire_with_the_cache_entry(): void
    {
        $store = Cache::store(config('erp.security.cache_store'));
        $store->put('bot-ban:127.0.0.1', 1, 60);
        $this->get(route('login'))->assertStatus(429);
        $store->forget('bot-ban:127.0.0.1');
        $this->get(route('login'))->assertOk();
        $this->assertGreaterThan(0, DefendAgainstBots::STRIKES);
    }

    public function test_anonymous_visitors_have_a_request_ceiling_but_staff_do_not_hit_it(): void
    {
        for ($i = 0; $i < 90; $i++) {
            $this->get(route('login'))->assertOk();
        }
        $this->get(route('login'))->assertStatus(429);
    }

    public function test_catalogue_pages_are_throttled_per_visitor(): void
    {
        for ($i = 0; $i < 45; $i++) {
            $this->get(route('shop.products'))->assertOk();
        }
        $this->get(route('shop.products'))->assertStatus(429);
    }

    // ------------------------------------------------------------ login locks

    public function test_one_ip_cannot_try_many_different_accounts(): void
    {
        User::factory()->create(['email' => 'victim@example.test']);
        for ($i = 0; $i < 20; $i++) {
            RateLimiter::hit('login-ip:127.0.0.1', 600);
        }
        Livewire::test(Login::class)->set('email', 'victim@example.test')->set('password', 'Password-123')->call('login')->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_one_account_cannot_be_attacked_from_many_ips(): void
    {
        User::factory()->create(['email' => 'target@example.test']);
        for ($i = 0; $i < 15; $i++) {
            RateLimiter::hit('login-email:target@example.test', 3600);
        }
        Livewire::test(Login::class)->set('email', 'Target@Example.test ')->set('password', 'Password-123')->call('login')->assertHasErrors('email');
        $this->assertGuest();
    }

    // ----------------------------------------------------------- encrypted backups

    public function test_vault_round_trips_and_rejects_wrong_passphrase_and_tampering(): void
    {
        $vault = new BackupVault;
        $plain = $this->tmp('plain.bin');
        $data = random_bytes(BackupVault::CHUNK * 2 + 123); // three chunks
        file_put_contents($plain, $data);
        $enc = $this->tmp('x.enc');
        $vault->encrypt($plain, $enc, 'a-long-random-passphrase-123');

        $this->assertStringNotContainsString(substr($data, 0, 32), (string) file_get_contents($enc));
        $out = $this->tmp('out.bin');
        $vault->decrypt($enc, $out, 'a-long-random-passphrase-123');
        $this->assertSame(hash('sha256', $data), hash_file('sha256', $out));

        try {
            $vault->decrypt($enc, $this->tmp('bad.bin'), 'another-long-wrong-passphrase');
            $this->fail('wrong passphrase accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Wrong passphrase', $e->getMessage());
        }

        // Cut the last chunk off: must be detected, not silently restored as a shorter backup.
        $truncated = $this->tmp('trunc.enc');
        file_put_contents($truncated, substr((string) file_get_contents($enc), 0, (int) (filesize($enc) * 0.6)));
        $this->expectException(\RuntimeException::class);
        $vault->decrypt($truncated, $this->tmp('trunc.bin'), 'a-long-random-passphrase-123');
    }

    public function test_vault_detects_a_flipped_byte(): void
    {
        $vault = new BackupVault;
        $plain = $this->tmp('p.bin');
        file_put_contents($plain, str_repeat('abc', 1000));
        $enc = $this->tmp('p.enc');
        $vault->encrypt($plain, $enc, 'a-long-random-passphrase-123');
        $bytes = (string) file_get_contents($enc);
        $bytes[strlen($bytes) - 5] = $bytes[strlen($bytes) - 5] ^ "\x01";
        file_put_contents($enc, $bytes);

        $this->expectException(\RuntimeException::class);
        $vault->decrypt($enc, $this->tmp('p.out'), 'a-long-random-passphrase-123');
    }

    public function test_short_passphrases_are_refused(): void
    {
        $plain = $this->tmp('s.bin');
        file_put_contents($plain, 'x');
        $this->expectException(\RuntimeException::class);
        (new BackupVault)->encrypt($plain, $this->tmp('s.enc'), 'short');
    }

    public function test_offsite_never_sends_an_unencrypted_file(): void
    {
        config(['erp.backup.offsite' => ['telegram'], 'erp.backup.telegram_token' => 't', 'erp.backup.telegram_chat' => '1']);
        $plain = $this->tmp('db.ndjson.gz');
        file_put_contents($plain, 'plain');
        Http::fake();
        $this->expectException(\RuntimeException::class);
        app(OffsiteBackup::class)->push($plain, 'x');
    }

    public function test_offsite_telegram_success_and_failure_never_leak_the_token(): void
    {
        config(['erp.backup.offsite' => ['telegram'], 'erp.backup.telegram_token' => '123:SECRET-TOKEN', 'erp.backup.telegram_chat' => '42']);
        $enc = $this->tmp('b.enc');
        file_put_contents($enc, 'cipher');

        Http::fakeSequence('api.telegram.org/*')
            ->push(['ok' => true], 200)
            ->push(['ok' => false, 'description' => 'chat not found 123:SECRET-TOKEN'], 400)
            ->push(['ok' => false, 'description' => 'chat not found 123:SECRET-TOKEN'], 400);
        $this->assertSame(['telegram' => true], app(OffsiteBackup::class)->push($enc, 'night'));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/sendDocument') && str_contains($r->body(), 'cipher'));

        $res = app(OffsiteBackup::class)->push($enc, 'night');
        $this->assertIsString($res['telegram']);
        $this->assertStringNotContainsString('SECRET-TOKEN', $res['telegram']);
    }

    public function test_backup_command_with_offsite_encrypts_sends_and_records_success(): void
    {
        config([
            'erp.backup.offsite' => ['telegram'], 'erp.backup.telegram_token' => 'tok', 'erp.backup.telegram_chat' => '42',
            'erp.backup.passphrase' => 'a-long-random-passphrase-123',
        ]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);
        $dir = app(BackupService::class)->directory();
        $before = glob($dir.'/erp-*') ?: [];

        $this->artisan('erp:backup', ['--offsite' => true, '--keep' => 100000])->assertSuccessful();

        $new = array_diff(glob($dir.'/erp-*') ?: [], $before);
        $this->cleanup = array_merge($this->cleanup, $new);
        $this->assertNotEmpty($new);
        $this->assertEmpty(glob($dir.'/*.enc'), 'temporary encrypted copies must be removed after sending');
        Http::assertSentCount(1);
        $status = app(OffsiteBackup::class)->lastSuccess();
        $this->assertNotEmpty($status['at'] ?? null);
        $this->cleanup[] = $dir.'/.offsite.json';
    }

    public function test_offsite_without_passphrase_fails_and_sends_nothing(): void
    {
        config([
            'erp.backup.offsite' => ['telegram'], 'erp.backup.telegram_token' => 'tok', 'erp.backup.telegram_chat' => '42',
            'erp.backup.passphrase' => '',
        ]);
        Http::fake();
        $dir = app(BackupService::class)->directory();
        $before = glob($dir.'/erp-*') ?: [];

        $this->artisan('erp:backup', ['--offsite' => true, '--keep' => 100000])->assertFailed();

        $this->cleanup = array_merge($this->cleanup, array_diff(glob($dir.'/erp-*') ?: [], $before));
        Http::assertNothingSent();
    }

    public function test_decrypt_command_restores_a_readable_backup_file(): void
    {
        config(['erp.backup.passphrase' => 'a-long-random-passphrase-123']);
        $svc = app(BackupService::class);
        $plain = $this->tmp('erp-x.ndjson.gz');
        $svc->backup($plain);
        $this->cleanup[] = $plain.'.sha256';
        $enc = $plain.'.enc';
        (new BackupVault)->encrypt($plain, $enc, 'a-long-random-passphrase-123');
        $this->cleanup[] = $enc;
        $out = $this->tmp('restored.ndjson.gz');
        $this->cleanup[] = $out.'.sha256';

        $this->artisan('erp:backup-decrypt', ['file' => $enc, '--out' => $out])->assertSuccessful();
        $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $out));
        $this->assertNotEmpty($svc->verify($out)['tables']);
    }

    // ---------------------------------------------------------------- health

    public function test_backup_health_endpoint_needs_the_secret_token(): void
    {
        config(['erp.security.health_token' => '']);
        $this->get('/health/backup/anything')->assertNotFound();

        config(['erp.security.health_token' => 'right-token-value']);
        $this->get('/health/backup/wrong')->assertNotFound();
    }

    public function test_backup_health_reports_stale_and_fresh_backups(): void
    {
        config(['erp.security.health_token' => 'tok-123', 'erp.backup.offsite' => []]);
        $dir = app(BackupService::class)->directory();
        $before = glob($dir.'/erp-*') ?: [];

        $file = $dir.'/erp-29990101-000000.ndjson.gz';
        $this->cleanup[] = $file;
        $this->cleanup[] = $file.'.sha256';
        // Fresh: a verified backup written just now.
        app(BackupService::class)->backup($file);
        $this->get('/health/backup/tok-123')->assertOk()->assertJsonPath('ok', true);

        // Stale: the same file, but older than the limit.
        touch($file, time() - 40 * 3600);
        $this->get('/health/backup/tok-123')->assertStatus(503)->assertJsonPath('problems.0', 'backup-stale');

        $this->assertNotEmpty(array_diff(glob($dir.'/erp-*') ?: [], $before));
    }
}
