<div class="mx-auto max-w-3xl space-y-4"
     x-data="{
        ctx: null,
        focusScan() { this.$nextTick(() => this.$refs.scan?.focus()) },
        beep(ok) {
            try {
                this.ctx ??= new (window.AudioContext || window.webkitAudioContext)();
                const tones = ok ? [[1200, 0.12]] : [[300, 0.15], [220, 0.25]];
                let t = this.ctx.currentTime;
                tones.forEach(([f, d]) => {
                    const o = this.ctx.createOscillator(), g = this.ctx.createGain();
                    o.type = 'square'; o.frequency.value = f; g.gain.value = 0.15;
                    o.connect(g); g.connect(this.ctx.destination); o.start(t); o.stop(t + d); t += d + 0.03;
                });
            } catch (e) {}
        },
     }"
     x-init="focusScan()"
     @pos-beep.window="beep($event.detail.ok); focusScan()"
     @pos-focus-scan.window="focusScan()"
     @keydown.f4.window.prevent="$refs.scan.focus()">

    <div class="flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-bold">{{ __('Quick sale') }}</h1>
        <span class="text-sm text-slate-500">{{ $branch?->displayName() }}</span>
        @can('sales.create')
            <a href="{{ route('pos') }}" class="ms-auto text-sm text-brand-700 hover:underline">{{ __('Full point of sale') }}</a>
        @endcan
    </div>

    {{-- Scan --}}
    <div class="card card-body">
        <label class="form-label">{{ __('Scan the glasses barcode') }}</label>
        <input x-ref="scan" wire:model="scan" wire:keydown.enter.prevent="scanCode" class="form-input font-mono text-2xl" dir="ltr" autocomplete="off" placeholder="▌▌▌▌▌">
        @error('scan') <p class="form-error mt-1 text-base">{{ $message }}</p> @enderror
        <div class="mt-3">
            <button type="button" wire:click="$toggle('showCustom')" class="btn-secondary btn-sm">+ {{ __('Free item') }}</button>
            <span class="text-xs text-slate-500">{{ __('lenses, maintenance or anything else') }}</span>
        </div>
        @if ($showCustom)
            <form wire:submit="addCustomItem" class="mt-3 grid gap-3 rounded-lg border border-brand-200 bg-brand-50/40 p-3 sm:grid-cols-[1fr_9rem_auto] sm:items-end">
                <div>
                    <label class="form-label">{{ __('Description') }}</label>
                    <input wire:model="custom.name" class="form-input" maxlength="150" autocomplete="off" autofocus placeholder="{{ __('e.g. extra lenses, maintenance') }}">
                    @error('custom.name') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="form-label">{{ __('Price') }}</label>
                    <input wire:model="custom.price" inputmode="decimal" class="form-input" dir="ltr" autocomplete="off" placeholder="0.00">
                    @error('custom.price') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <button class="btn-primary">{{ __('Add to invoice') }}</button>
            </form>
        @endif
    </div>

    {{-- Just sold --}}
    @if ($lastSale)
        <div class="card card-body space-y-3 border-emerald-300 bg-emerald-50 text-center">
            <div class="text-lg font-bold text-emerald-800">✓ {{ __('Invoice :number completed.', ['number' => $lastSale->invoice_number]) }}</div>
            <div class="text-3xl font-bold text-emerald-900">{{ money($lastSale->total) }}</div>
            <div class="flex flex-wrap justify-center gap-2">
                <a href="{{ route('sales.receipt', $lastSale) }}" target="_blank" class="btn-primary"><x-icon name="printer" class="size-4" /> {{ __('Receipt') }}</a>
                <a href="{{ route('sales.invoice', $lastSale) }}" target="_blank" class="btn-secondary">A4</a>
                <a href="{{ route('sales.pdf', $lastSale) }}" class="btn-secondary">PDF</a>
            </div>
            <p class="text-sm text-slate-600">{{ __('Scan the next item to start a new sale.') }}</p>
        </div>
    @endif

    @if ($cart !== [])
        {{-- Items --}}
        <div class="card">
            <div class="divide-y divide-slate-100">
                @foreach (array_values($cart) as $i => $line)
                    @php $key = (string) $line['product_id']; @endphp
                    <div class="flex items-center gap-3 px-4 py-3" wire:key="q-{{ $key }}">
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium">{{ $line['name'] }}</div>
                            @if (! empty($line['custom']))<div class="text-xs text-brand-700">{{ __('Free item') }}</div>@endif
                            <div class="font-mono text-xs text-slate-500" dir="ltr">{{ $line['sku'] }}
                                @if ($line['track'] && isset($stock[$line['product_id']]) && $stock[$line['product_id']]->available() < $line['qty'])
                                    <span class="text-rose-600">· {{ __('Only :n available', ['n' => $stock[$line['product_id']]->available()]) }}</span>
                                @elseif ($line['track'] && ! isset($stock[$line['product_id']]))
                                    <span class="text-rose-600">· {{ __('Only :n available', ['n' => 0]) }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" wire:click="decrement('{{ $key }}')" class="btn-secondary btn-sm">−</button>
                            <span class="w-8 text-center font-semibold">{{ $line['qty'] }}</span>
                            <button type="button" wire:click="increment('{{ $key }}')" class="btn-secondary btn-sm">+</button>
                        </div>
                        <div class="w-28 text-end font-semibold">{{ money($totals['lines'][$i]['line_total'] ?? 0) }}</div>
                        <button type="button" wire:click="remove('{{ $key }}')" class="text-rose-600" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="size-4" /></button>
                    </div>
                @endforeach
            </div>
            <div class="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-2xl font-bold">
                <span>{{ __('Total') }}</span><span>{{ money($totals['total']) }}</span>
            </div>
            @error('cart') <p class="form-error p-3">{{ $message }}</p> @enderror
        </div>

        {{-- Customer and payment --}}
        <form wire:submit="complete" class="card card-body space-y-3">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="form-label">{{ __('Phone') }}</label>
                    <input wire:model.live.debounce.400ms="phone" class="form-input" dir="ltr" inputmode="tel" autocomplete="off">
                    @error('phone') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="form-label">{{ __('Customer name') }}</label>
                    <input wire:model="name" class="form-input" autocomplete="off">
                    @error('name') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
            @if ($existingCustomer)
                <p class="text-sm text-emerald-700">{{ __('Existing customer') }}: {{ $existingCustomer->name }}</p>
                @include('livewire.sales.partials.customer-panel')
            @endif

            <div>
                <label class="form-label">{{ __('Payment method') }}</label>
                <div class="flex flex-wrap gap-2">
                    @foreach ($methods as $m)
                        <label class="cursor-pointer">
                            <input type="radio" wire:model="method" value="{{ $m->value }}" class="peer sr-only">
                            <span class="btn-secondary peer-checked:bg-brand-600 peer-checked:text-white">{{ $m->label() }}</span>
                        </label>
                    @endforeach
                </div>
                @error('method') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            @if ($prescriptions->isNotEmpty())
                <div>
                    <label class="form-label">{{ __('Link a prescription (optional)') }}</label>
                    <select wire:model.live="prescriptionId" class="form-input">
                        <option value="">—</option>
                        @foreach ($prescriptions as $rx)<option value="{{ $rx->id }}">{{ $rx->number }} — {{ $rx->examined_on->toDateString() }} — {{ __('rx.'.$rx->type) }}</option>@endforeach
                    </select>
                    @error('prescription_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="rounded-lg border border-slate-200 p-3">
                <label class="flex items-center gap-2">
                    <input type="checkbox" wire:model.live="deliverLater" class="rounded border-slate-300">
                    {{ __('Deliver later (glasses being made)') }}
                </label>
                @if ($deliverLater)
                    <div class="mt-2 flex items-center gap-2">
                        <span class="text-sm text-slate-600">{{ __('Delivery date') }}</span>
                        <input type="date" wire:model="deliveryDueOn" class="form-input w-auto py-1" min="{{ today()->toDateString() }}">
                    </div>
                @endif
                @error('deliveryDueOn') <p class="form-error">{{ $message }}</p> @enderror
                @error('delivery_due_on') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <textarea wire:model="notes" rows="1" class="form-input" placeholder="{{ __('Notes') }}"></textarea>

            @foreach ($errors->getMessages() as $field => $messages)
                @unless (in_array($field, ['scan', 'cart', 'phone', 'name', 'method', 'notes'], true))<p class="form-error">{{ $messages[0] }}</p>@endunless
            @endforeach

            <div class="grid grid-cols-3 gap-2">
                <button type="button" wire:click="newSale" wire:confirm="{{ __('Clear the cart?') }}" class="btn-secondary">{{ __('Clear') }}</button>
                <button class="btn-success col-span-2 py-3 text-lg" wire:loading.attr="disabled" wire:target="complete">
                    <span wire:loading.remove wire:target="complete">{{ __('Complete sale') }} — {{ money($totals['total']) }}</span>
                    <span wire:loading wire:target="complete">…</span>
                </button>
            </div>
        </form>
    @elseif (! $lastSale)
        <div class="card card-body py-16 text-center text-slate-400">
            <x-icon name="cart" class="mx-auto mb-3 size-10" />
            {{ __('Scan a barcode to start the sale.') }}
        </div>
    @endif
</div>
