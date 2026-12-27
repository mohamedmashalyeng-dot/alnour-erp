<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Users\Services\TwoFactorService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Sign in')]
class Login extends Component
{
    /** Minutes the second step stays open after a correct password. */
    private const CHALLENGE_MINUTES = 5;

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    /** True while we wait for the authenticator / recovery code. The user id lives in the session, never here. */
    public bool $challenge = false;

    public string $code = '';

    public function login(AuditLogger $audit)
    {
        $this->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        // Three independent ceilings, so neither a single bot nor a distributed one can guess passwords:
        //  - this email from this IP: 5 failures a minute;
        //  - this IP against any email: 20 failures in 10 minutes (credential stuffing);
        //  - this email from anywhere: 15 failures an hour (a botnet rotating IPs against one account).
        $email = Str::transliterate(Str::lower(trim($this->email)));
        $key = $email.'|'.request()->ip();
        $ipKey = 'login-ip:'.request()->ip();
        $emailKey = 'login-email:'.$email;
        $this->ensureNotLocked([[$key, 5], [$ipKey, 20], [$emailKey, 15]]);

        $credentials = ['email' => $this->email, 'password' => $this->password, 'is_active' => true];
        $provider = Auth::guard('web')->getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        if (! $user || ! $provider->validateCredentials($user, $credentials)) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($ipKey, 600);
            RateLimiter::hit($emailKey, 3600);
            $audit->log('auth.failed', null, [], ['email' => Str::limit($this->email, 100)]);
            throw ValidationException::withMessages(['email' => __('These credentials do not match our records.')]);
        }

        RateLimiter::clear($key);

        if ($user->hasTwoFactor()) {
            // Password is right but the person is not yet proven: nobody is logged in until the code is accepted.
            session(['login.2fa' => ['id' => $user->id, 'remember' => $this->remember, 'until' => now()->addMinutes(self::CHALLENGE_MINUTES)->timestamp]]);
            $this->challenge = true;
            $this->password = '';
            $this->code = '';

            return null;
        }

        return $this->finish($user, $this->remember, $audit);
    }

    public function verifyCode(AuditLogger $audit, TwoFactorService $twoFactor)
    {
        $this->validate(['code' => ['required', 'string', 'max:32']]);

        $pending = session('login.2fa');
        $user = is_array($pending) && ($pending['until'] ?? 0) >= now()->timestamp ? User::where('is_active', true)->find($pending['id'] ?? 0) : null;
        if (! $user) {
            $this->cancelChallenge();
            throw ValidationException::withMessages(['email' => __('Your sign-in expired. Enter your password again.')]);
        }

        $key = 'login-2fa:'.$user->id;
        $ipKey = 'login-2fa-ip:'.request()->ip();
        $this->ensureNotLocked([[$key, 5], [$ipKey, 20]]);

        if (! $twoFactor->check($user, $this->code)) {
            RateLimiter::hit($key, 300);
            RateLimiter::hit($ipKey, 600);
            $audit->log('auth.2fa.failed', null, [], ['user_id' => $user->id]);
            $this->code = '';
            throw ValidationException::withMessages(['code' => __('The code is not correct or was already used.')]);
        }

        RateLimiter::clear($key);
        session()->forget('login.2fa');

        return $this->finish($user, (bool) ($pending['remember'] ?? false), $audit);
    }

    public function cancelChallenge(): void
    {
        session()->forget('login.2fa');
        $this->challenge = false;
        $this->code = '';
        $this->password = '';
    }

    private function finish(User $user, bool $remember, AuditLogger $audit)
    {
        Auth::login($user, $remember);
        session()->regenerate();

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->save();
        session(['locale' => $user->locale]);
        $audit->log('auth.login', $user);

        return $this->redirectIntended(route('dashboard'), navigate: false);
    }

    /** @param  list<array{0:string,1:int}>  $limits */
    private function ensureNotLocked(array $limits): void
    {
        foreach ($limits as [$k, $max]) {
            if (RateLimiter::tooManyAttempts($k, $max)) {
                event(new Lockout(request()));
                throw ValidationException::withMessages([
                    'email' => __('Too many login attempts. Please try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($k)]),
                ]);
            }
        }
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
