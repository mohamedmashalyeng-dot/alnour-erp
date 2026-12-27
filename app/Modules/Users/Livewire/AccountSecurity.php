<?php

namespace App\Modules\Users\Livewire;

use App\Models\User;
use App\Modules\Catalog\Services\CodeGenerator;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Users\Services\TwoFactorService;
use App\Modules\Users\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Every signed-in user's own security page: change password, two-factor authentication, recovery codes.
 * Acts only on the signed-in user (never an id from the browser).
 */
#[Title('Account security')]
class AccountSecurity extends Component
{
    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public string $code = '';

    public string $password = '';

    /** @var list<string> shown once, right after they are generated */
    public array $recoveryCodes = [];

    public function changePassword(AuditLogger $audit): void
    {
        $user = $this->me();
        $this->throttle('pw');
        $this->validate([
            'currentPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', 'same:newPasswordConfirmation', Password::defaults(), 'different:currentPassword'],
        ], [], ['currentPassword' => __('Current password'), 'newPassword' => __('New password')]);

        if (! Hash::check($this->currentPassword, $user->password)) {
            RateLimiter::hit($this->throttleKey('pw'), 300);
            throw ValidationException::withMessages(['currentPassword' => __('The password is not correct.')]);
        }

        $user->forceFill(['password' => $this->newPassword, 'password_changed_at' => now()])->save();
        // Anyone who had this account open elsewhere (a stolen session, a forgotten PC) is signed out.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
        }
        $audit->log('auth.password_changed', $user);
        $this->reset('currentPassword', 'newPassword', 'newPasswordConfirmation');
        session()->flash('status', __('Password changed. Other devices were signed out.'));
    }

    public function startTwoFactor(TwoFactorService $twoFactor): void
    {
        $twoFactor->start($this->me());
        $this->reset('code', 'recoveryCodes');
    }

    public function confirmTwoFactor(TwoFactorService $twoFactor): void
    {
        $this->validate(['code' => ['required', 'string', 'max:12']]);
        $this->throttle('2fa-setup');
        try {
            $this->recoveryCodes = $twoFactor->confirm($this->me(), $this->code);
        } catch (ValidationException $e) {
            RateLimiter::hit($this->throttleKey('2fa-setup'), 300);
            throw $e;
        }
        $this->reset('code');
    }

    public function cancelSetup(): void
    {
        $user = $this->me();
        if (! $user->hasTwoFactor()) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        }
        $this->reset('code');
    }

    public function disableTwoFactor(TwoFactorService $twoFactor): void
    {
        $this->validate(['password' => ['required', 'string']]);
        $this->throttle('pw');
        $this->guarded(fn () => $twoFactor->disable($this->me(), $this->password));
        $this->reset('password', 'recoveryCodes');
    }

    public function regenerateCodes(TwoFactorService $twoFactor): void
    {
        $this->validate(['password' => ['required', 'string']]);
        $this->throttle('pw');
        $this->recoveryCodes = $this->guarded(fn () => $twoFactor->regenerateRecoveryCodes($this->me(), $this->password));
        $this->reset('password');
    }

    public function dismissCodes(): void
    {
        $this->recoveryCodes = [];
    }

    public function render(TwoFactorService $twoFactor)
    {
        $user = $this->me();
        $pendingQr = null;
        if (! $user->hasTwoFactor() && filled($user->two_factor_secret)) {
            $pendingQr = app(CodeGenerator::class)->qrSvg(Totp::uri($user->two_factor_secret, $user->email, (string) config('app.name')), 5);
        }

        return view('livewire.users.account-security', [
            'user' => $user,
            'enabled' => $user->hasTwoFactor(),
            'pending' => ! $user->hasTwoFactor() && filled($user->two_factor_secret),
            'secret' => $pendingQr ? $user->two_factor_secret : null,
            'qr' => $pendingQr,
            'remaining' => $twoFactor->remainingRecoveryCodes($user),
            'mustEnable' => (bool) config('erp.security.require_2fa_for_admins') && $user->hasAnyRole(['super-admin', 'admin']) && ! $user->hasTwoFactor(),
        ]);
    }

    private function me(): User
    {
        return User::findOrFail(auth()->id());
    }

    private function throttleKey(string $what): string
    {
        return "acct-$what:".auth()->id();
    }

    private function throttle(string $what): void
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey($what), 5)) {
            throw ValidationException::withMessages(['password' => __('Too many login attempts. Please try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($this->throttleKey($what))])]);
        }
    }

    private function guarded(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            RateLimiter::hit($this->throttleKey('pw'), 300);
            throw $e;
        }
    }
}
