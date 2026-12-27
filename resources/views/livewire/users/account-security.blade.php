<div class="mx-auto max-w-2xl space-y-6">
    <x-page-header :title="__('Account security')" />

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    @if ($mustEnable)
        <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            {{ __('Administrators must turn on two-factor authentication before using the system.') }}
        </div>
    @endif

    {{-- Recovery codes are shown once, right after they are created --}}
    @if ($recoveryCodes)
        <div class="card border-amber-300">
            <div class="card-body space-y-3">
                <h2 class="font-semibold text-slate-900">{{ __('Your recovery codes') }}</h2>
                <p class="text-sm text-slate-600">{{ __('Save these codes somewhere safe (a password manager or a printed page). Each works once if you lose your phone. They will not be shown again.') }}</p>
                <div class="grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-3 font-mono text-sm sm:grid-cols-4" dir="ltr">
                    @foreach ($recoveryCodes as $c)<span>{{ $c }}</span>@endforeach
                </div>
                <button type="button" wire:click="dismissCodes" class="btn-secondary">{{ __('I saved them') }}</button>
            </div>
        </div>
    @endif

    {{-- Two-factor --}}
    <div class="card">
        <div class="card-body space-y-4">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold text-slate-900">{{ __('Two-factor authentication') }}</h2>
                @if ($enabled)<x-status-badge color="emerald">{{ __('On') }}</x-status-badge>@else<x-status-badge color="slate">{{ __('Off') }}</x-status-badge>@endif
            </div>

            @if ($enabled)
                <p class="text-sm text-slate-600">{{ __('Signing in needs your password and a code from your authenticator app. Recovery codes left: :n', ['n' => $remaining]) }}</p>
                <div>
                    <label class="form-label" for="pw-2fa">{{ __('Password') }}</label>
                    <input wire:model="password" id="pw-2fa" type="password" autocomplete="current-password" class="form-input max-w-xs" dir="ltr">
                    @error('password') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="regenerateCodes" class="btn-secondary">{{ __('New recovery codes') }}</button>
                    <button type="button" wire:click="disableTwoFactor" wire:confirm="{{ __('Turn off two-factor authentication?') }}" class="btn-secondary text-rose-600">{{ __('Turn off') }}</button>
                </div>
            @elseif ($pending)
                <ol class="list-decimal space-y-3 ps-5 text-sm text-slate-700">
                    <li>{{ __('Install an authenticator app (Google Authenticator, Microsoft Authenticator, Authy…).') }}</li>
                    <li>{{ __('Scan this code with the app, or type the key by hand.') }}
                        <div class="mt-2 inline-block rounded-lg border border-slate-200 bg-white p-2">{!! $qr !!}</div>
                        <div class="mt-1 font-mono text-xs tracking-wider text-slate-500" dir="ltr">{{ $secret }}</div>
                    </li>
                    <li>{{ __('Enter the 6-digit code the app shows.') }}</li>
                </ol>
                <div>
                    <input wire:model="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="12" class="form-input max-w-[10rem] text-center tracking-widest" dir="ltr" placeholder="123456">
                    @error('code') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex gap-2">
                    <button type="button" wire:click="confirmTwoFactor" class="btn-primary">{{ __('Confirm and turn on') }}</button>
                    <button type="button" wire:click="cancelSetup" class="btn-secondary">{{ __('Cancel') }}</button>
                </div>
            @else
                <p class="text-sm text-slate-600">{{ __('Adds a second step at sign-in: even if someone learns your password, they cannot get in without your phone.') }}</p>
                <button type="button" wire:click="startTwoFactor" class="btn-primary">{{ __('Set up two-factor authentication') }}</button>
            @endif
        </div>
    </div>

    {{-- Password --}}
    <div class="card">
        <form wire:submit="changePassword" class="card-body space-y-4">
            <h2 class="font-semibold text-slate-900">{{ __('Change password') }}</h2>
            <div>
                <label class="form-label" for="cp">{{ __('Current password') }}</label>
                <input wire:model="currentPassword" id="cp" type="password" autocomplete="current-password" class="form-input max-w-sm" dir="ltr">
                @error('currentPassword') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="form-label" for="np">{{ __('New password') }}</label>
                <input wire:model="newPassword" id="np" type="password" autocomplete="new-password" class="form-input max-w-sm" dir="ltr">
                @error('newPassword') <p class="form-error">{{ $message }}</p> @enderror
                <p class="mt-1 text-xs text-slate-500">{{ __('At least 10 characters with upper and lower case letters and digits.') }}</p>
            </div>
            <div>
                <label class="form-label" for="npc">{{ __('Repeat the new password') }}</label>
                <input wire:model="newPasswordConfirmation" id="npc" type="password" autocomplete="new-password" class="form-input max-w-sm" dir="ltr">
            </div>
            <button type="submit" class="btn-primary">{{ __('Change password') }}</button>
        </form>
    </div>
</div>
