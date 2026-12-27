<?php

namespace App\Modules\Users\Services;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Users\Support\Totp;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Two-factor authentication (authenticator-app codes + one-time recovery codes).
 *
 * Enrolment is two steps so a user can never lock themself out with a QR code that was not scanned:
 * start() stores a secret that does NOT count yet; confirm() accepts it only after a valid code from the app.
 */
class TwoFactorService
{
    public const RECOVERY_CODES = 8;

    public function __construct(private AuditLogger $audit) {}

    /** Create (or replace) a pending secret. Only the user themself may do this. */
    public function start(User $user): string
    {
        $this->ownOnly($user);
        if ($user->hasTwoFactor()) {
            throw ValidationException::withMessages(['code' => __('Two-factor authentication is already on.')]);
        }
        $secret = Totp::generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => 0])->save();

        return $secret;
    }

    /**
     * @return list<string> the recovery codes, shown to the user exactly once
     */
    public function confirm(User $user, string $code): array
    {
        $this->ownOnly($user);
        if ($user->hasTwoFactor() || blank($user->two_factor_secret)) {
            throw ValidationException::withMessages(['code' => __('Start the setup first.')]);
        }
        $step = Totp::verify($user->two_factor_secret, $code);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => __('The code is not correct. Check the time on your phone and try again.')]);
        }
        $codes = $this->newRecoveryCodes();
        $user->forceFill([
            'two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => array_map(fn ($c) => $this->hash($c), $codes),
        ])->save();
        $this->audit->log('auth.2fa.enabled', $user);

        return $codes;
    }

    /** Turning it off needs the account password, so a hijacked open session cannot strip the protection. */
    public function disable(User $user, string $password): void
    {
        $this->ownOnly($user);
        $this->requirePassword($user, $password);
        $this->clear($user);
        $this->audit->log('auth.2fa.disabled', $user);
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user, string $password): array
    {
        $this->ownOnly($user);
        $this->requirePassword($user, $password);
        if (! $user->hasTwoFactor()) {
            throw ValidationException::withMessages(['password' => __('Two-factor authentication is not on.')]);
        }
        $codes = $this->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => $this->hash($c), $codes)])->save();
        $this->audit->log('auth.2fa.recovery_regenerated', $user);

        return $codes;
    }

    /** An administrator removes someone else's second factor (lost phone). The user must enrol again. */
    public function reset(User $target): void
    {
        Gate::authorize('users.manage');
        if ($target->isSuperAdmin() && ! auth()->user()?->isSuperAdmin()) {
            abort(403);
        }
        $this->clear($target);
        $this->audit->log('auth.2fa.reset', $target);
    }

    /** Login challenge: a current authenticator code (single use) or an unused recovery code. */
    public function check(User $user, string $input): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }
        $step = Totp::verify($user->two_factor_secret, $input, (int) $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        }

        $candidate = $this->normalise($input);
        if ($candidate === '' || strlen($candidate) < 8) {
            return false;
        }
        $hash = $this->hash($candidate);
        $codes = (array) $user->two_factor_recovery_codes;
        foreach ($codes as $i => $stored) {
            if (hash_equals((string) $stored, $hash)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                $this->audit->log('auth.2fa.recovery_used', $user, [], ['remaining' => count($codes)]);

                return true;
            }
        }

        return false;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count((array) $user->two_factor_recovery_codes);
    }

    private function clear(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => 0])->save();
    }

    private function ownOnly(User $user): void
    {
        abort_unless(auth()->id() === $user->id, 403);
    }

    private function requirePassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => __('The password is not correct.')]);
        }
    }

    /** @return list<string> e.g. "k3f9a-82bdq" (10 random characters, no look-alike letters) */
    private function newRecoveryCodes(): array
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $codes = [];
        while (count($codes) < self::RECOVERY_CODES) {
            $raw = '';
            for ($i = 0; $i < 10; $i++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }

        return $codes;
    }

    private function normalise(string $code): string
    {
        return Str::lower(preg_replace('/[^a-zA-Z0-9]/', '', $code) ?? '');
    }

    /** Recovery codes carry ~50 bits of randomness, so a fast hash is enough (and they are encrypted at rest too). */
    private function hash(string $code): string
    {
        return hash_hmac('sha256', $this->normalise($code), (string) config('app.key'));
    }
}
