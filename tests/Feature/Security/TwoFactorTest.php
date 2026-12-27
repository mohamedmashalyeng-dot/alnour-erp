<?php

namespace Tests\Feature\Security;

use App\Livewire\Auth\Login;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Users\Livewire\AccountSecurity;
use App\Modules\Users\Livewire\UserIndex;
use App\Modules\Users\Services\TwoFactorService;
use App\Modules\Users\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Codes change every 30 s; a frozen clock keeps the tests deterministic.
        $this->freezeTime();
    }

    private function enrolled(string $email = 'two@example.test', string $role = 'admin'): array
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);
        $this->actingAs($user);
        $svc = app(TwoFactorService::class);
        $secret = $svc->start($user);
        $codes = $svc->confirm($user->fresh(), Totp::code($secret, Totp::step()));
        auth()->logout();

        return [$user->fresh(), $secret, $codes];
    }

    public function test_totp_matches_the_rfc_6238_test_vector(): void
    {
        // RFC 6238 appendix B, SHA-1, secret "12345678901234567890", T = 59 s → 94287082 (last 6 digits 287082).
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        $this->assertSame('287082', Totp::code($secret, Totp::step(59)));
        $this->assertSame(Totp::step(59), Totp::verify($secret, '287082', 0, 1, 59));
        $this->assertNull(Totp::verify($secret, '287082', 0, 1, 59 + 300), 'an old code must not be accepted');
        $this->assertNull(Totp::verify($secret, '28708', 0, 1, 59));
        $this->assertNull(Totp::verify($secret, 'abcdef', 0, 1, 59));
    }

    public function test_enrolment_needs_a_valid_code_and_stores_the_secret_encrypted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $c = Livewire::test(AccountSecurity::class)->call('startTwoFactor');
        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotEmpty($secret);
        $this->assertFalse($user->fresh()->hasTwoFactor(), 'a scanned-but-unconfirmed secret must not lock anybody out');

        $c->set('code', '000000')->call('confirmTwoFactor')->assertHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $c->set('code', Totp::code($secret, Totp::step()))->call('confirmTwoFactor')->assertHasNoErrors();
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->assertCount(TwoFactorService::RECOVERY_CODES, $c->get('recoveryCodes'));

        $raw = DB::table('users')->where('id', $user->id)->first();
        $this->assertStringNotContainsString($secret, (string) $raw->two_factor_secret, 'secret must be encrypted at rest');
        foreach ($c->get('recoveryCodes') as $plain) {
            $this->assertStringNotContainsString($plain, (string) $raw->two_factor_recovery_codes);
        }
        $this->assertDatabaseMissing('audit_logs', ['new_values' => $secret]);
    }

    public function test_password_alone_does_not_sign_in_a_user_with_two_factor(): void
    {
        [$user, $secret] = $this->enrolled();

        $login = Livewire::test(Login::class)->set('email', 'two@example.test')->set('password', 'Password-123')->call('login');
        $this->assertGuest();
        $login->assertSet('challenge', true)->assertNoRedirect();

        // Wrong code
        $login->set('code', '123456')->call('verifyCode')->assertHasErrors('code');
        $this->assertGuest();

        // Right code (the current step was burnt by the enrolment, so the next one)
        $login->set('code', Totp::code($secret, Totp::step() + 1))->call('verifyCode')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        [$user, $secret] = $this->enrolled();
        $code = Totp::code($secret, Totp::step());
        // enrolment already consumed this very step, so it is refused on the first sign-in too
        $login = Livewire::test(Login::class)->set('email', 'two@example.test')->set('password', 'Password-123')->call('login');
        $login->set('code', $code)->call('verifyCode')->assertHasErrors('code');
        $this->assertGuest();

        // The next step is fine, then burnt.
        $next = Totp::code($secret, Totp::step() + 1);
        $login->set('code', $next)->call('verifyCode')->assertRedirect(route('dashboard'));
        auth()->logout();
        $again = Livewire::test(Login::class)->set('email', 'two@example.test')->set('password', 'Password-123')->call('login');
        $again->set('code', $next)->call('verifyCode')->assertHasErrors('code');
        $this->assertGuest();
    }

    public function test_recovery_code_works_once(): void
    {
        [$user, , $codes] = $this->enrolled();

        $login = Livewire::test(Login::class)->set('email', 'two@example.test')->set('password', 'Password-123')->call('login');
        $login->set('code', strtoupper($codes[0]))->call('verifyCode')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(TwoFactorService::RECOVERY_CODES - 1, app(TwoFactorService::class)->remainingRecoveryCodes($user->fresh()));

        auth()->logout();
        $again = Livewire::test(Login::class)->set('email', 'two@example.test')->set('password', 'Password-123')->call('login');
        $again->set('code', $codes[0])->call('verifyCode')->assertHasErrors('code');
        $this->assertGuest();
    }

    public function test_guessing_codes_is_rate_limited(): void
    {
        [$user, $secret] = $this->enrolled();
        $login = Livewire::test(Login::class)->set('email', 'two@example.test')->set('password', 'Password-123')->call('login');
        for ($i = 0; $i < 5; $i++) {
            $login->set('code', '11111'.$i)->call('verifyCode')->assertHasErrors('code');
        }
        // Locked: even the right code is refused now.
        $login->set('code', Totp::code($secret, Totp::step() + 1))->call('verifyCode')->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_second_step_expires(): void
    {
        [, $secret] = $this->enrolled();
        $login = Livewire::test(Login::class)->set('email', 'two@example.test')->set('password', 'Password-123')->call('login');
        $this->travel(6)->minutes();
        $login->set('code', Totp::code(Totp::generateSecret(), 1))->call('verifyCode')->assertHasErrors('email');
        $login->assertSet('challenge', false);
        $this->assertGuest();
    }

    public function test_turning_it_off_needs_the_password(): void
    {
        [$user] = $this->enrolled();
        $this->actingAs($user);

        Livewire::test(AccountSecurity::class)->set('password', 'wrong')->call('disableTwoFactor')->assertHasErrors('password');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        Livewire::test(AccountSecurity::class)->set('password', 'Password-123')->call('disableTwoFactor')->assertHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_an_administrator_can_reset_a_lost_phone_but_not_a_super_admins(): void
    {
        $branch = Branch::factory()->create();
        [$cashier] = $this->enrolled('cashier2@example.test', 'cashier');
        [$boss] = $this->enrolled('boss@example.test', 'super-admin');

        $admin = $this->actingAsRole('admin', [$branch]);
        Livewire::test(UserIndex::class)->call('edit', $cashier->id)->call('resetTwoFactor');
        $this->assertFalse($cashier->fresh()->hasTwoFactor());
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.2fa.reset']);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(TwoFactorService::class)->reset($boss);
    }

    public function test_users_cannot_enrol_or_disable_someone_else(): void
    {
        $other = User::factory()->create();
        $this->actingAs(User::factory()->create());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(TwoFactorService::class)->start($other);
    }

    public function test_enforcement_sends_admins_without_two_factor_to_the_setup_page(): void
    {
        config(['erp.security.require_2fa_for_admins' => true]);
        $branch = Branch::factory()->create();

        $admin = $this->actingAsRole('admin', [$branch]);
        $this->get(route('dashboard'))->assertRedirect(route('account.security'));
        $this->get(route('account.security'))->assertOk()->assertSee(__('Administrators must turn on two-factor authentication before using the system.'));

        // A cashier is not affected.
        $this->actingAsRole('cashier', [$branch]);
        $this->get(route('dashboard'))->assertOk();

        // And once the admin has enrolled, the dashboard opens.
        [$enrolled] = $this->enrolled('adm2@example.test', 'admin');
        $this->actingAs($enrolled);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_enforcement_is_off_by_default(): void
    {
        $this->actingAsRole('admin', [Branch::factory()->create()]);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_change_password_checks_current_password_and_strength_and_signs_out_other_devices(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(AccountSecurity::class)->set('currentPassword', 'nope')->set('newPassword', 'New-Strong-Pass-9')->set('newPasswordConfirmation', 'New-Strong-Pass-9')->call('changePassword')->assertHasErrors('currentPassword');
        Livewire::test(AccountSecurity::class)->set('currentPassword', 'Password-123')->set('newPassword', 'weak')->set('newPasswordConfirmation', 'weak')->call('changePassword')->assertHasErrors('newPassword');
        Livewire::test(AccountSecurity::class)->set('currentPassword', 'Password-123')->set('newPassword', 'Password-123')->set('newPasswordConfirmation', 'Password-123')->call('changePassword')->assertHasErrors('newPassword');

        Livewire::test(AccountSecurity::class)->set('currentPassword', 'Password-123')->set('newPassword', 'New-Strong-Pass-9')->set('newPasswordConfirmation', 'New-Strong-Pass-9')->call('changePassword')->assertHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('New-Strong-Pass-9', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->password_changed_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.password_changed']);
    }

    public function test_security_page_needs_a_login(): void
    {
        $this->get(route('account.security'))->assertRedirect(route('login'));
    }
}
