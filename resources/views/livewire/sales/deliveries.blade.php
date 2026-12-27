<div>
    <x-page-header :title="__('Deliveries')" :subtitle="__('Invoices whose glasses have not been handed over yet, and what is left to collect on them.')">
        <x-slot:actions>
            <x-export-menu />
            @can('sales.create')<a href="{{ route('pos') }}" class="btn-primary"><x-icon name="cart" class="size-4" />{{ __('Point of sale') }}</a>@endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('Awaiting delivery')" :value="number_format($summary['pending'])" icon="clock" tone="amber" />
        <x-stat :label="__('Ready for pickup')" :value="number_format($summary['ready'])" icon="check" tone="sky" />
        <x-stat :label="__('Overdue deliveries')" :value="number_format($summary['overdue'])" icon="alert" tone="rose" />
        <x-stat :label="__('Left to collect')" :value="money($summary['to_collect'])" icon="cash" tone="emerald" />
    </div>

    <div class="mb-3 flex flex-wrap gap-2">
        @foreach (['open' => __('All pending deliveries'), 'pending' => __('Awaiting delivery'), 'ready' => __('Ready for pickup'), 'overdue' => __('Overdue deliveries'), 'delivered' => __('Delivered')] as $k => $label)
            <button type="button" wire:click="$set('tab', '{{ $k }}')" @class(['btn-sm', 'btn-primary' => $tab === $k, 'btn-secondary' => $tab !== $k])>{{ $label }}</button>
        @endforeach
    </div>

    <div class="card">
        <div class="grid gap-3 border-b border-slate-200 p-3 sm:grid-cols-3">
            <input wire:model.live.debounce.300ms="search" type="search" class="form-input sm:col-span-2" placeholder="{{ __('Invoice number, customer name or phone') }}">
            <select wire:model.live="branch" class="form-input" aria-label="{{ __('Branch') }}">
                @if ($canAll)<option value="0">{{ __('All branches') }}</option>@endif
                @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->displayName() }}</option>@endforeach
            </select>
        </div>
        @error('status') <p class="form-error px-3 pt-2">{{ $message }}</p> @enderror
        @error('delivery_due_on') <p class="form-error px-3 pt-2">{{ $message }}</p> @enderror
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th>{{ __('Invoice') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Items') }}</th><th>{{ __('Total') }}</th><th>{{ __('Paid') }}</th><th>{{ __('Remaining') }}</th>
                    <th>{{ $tab === 'delivered' ? __('Delivered on') : __('Delivery date') }}</th><th>{{ __('Status') }}</th><th></th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse ($sales as $s)
                    @php $due = max(0, $s->balanceDue()); @endphp
                    <tr wire:key="delivery-{{ $s->id }}" @class(['bg-rose-50/60' => $s->deliveryOverdue()])>
                        <td>
                            <a href="{{ route('sales.show', $s) }}" class="font-mono text-brand-700 hover:underline" dir="ltr">{{ $s->invoice_number }}</a>
                            <div class="text-xs text-slate-500" dir="ltr">{{ $s->sold_at?->format('Y-m-d') }} · {{ $s->branch->code }}</div>
                        </td>
                        <td>{{ $s->customer?->name ?? __('Walk-in customer') }}@if ($s->customer?->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $s->customer->phone }}</div>@endif</td>
                        <td class="max-w-xs whitespace-normal text-xs text-slate-600">{{ $s->items->map(fn ($i) => $i->product_name.($i->quantity > 1 ? ' ×'.$i->quantity : ''))->implode('، ') }}</td>
                        <td class="font-semibold">{{ money($s->total) }}</td>
                        <td>{{ money($s->paid_amount - $s->refunded_amount) }}</td>
                        <td @class(['font-semibold text-rose-700' => $due > 0, 'text-emerald-700' => $due === 0])>{{ money($due) }}</td>
                        <td class="whitespace-nowrap">
                            @if ($tab === 'delivered')
                                <span dir="ltr" class="text-xs">{{ $s->delivered_at?->format('Y-m-d H:i') }}</span>
                                @if ($s->deliverer)<div class="text-xs text-slate-500">{{ $s->deliverer->name }}</div>@endif
                            @elseif (auth()->user()->can('sales.deliver'))
                                <input type="date" value="{{ $s->delivery_due_on?->toDateString() }}" wire:change="reschedule({{ $s->id }}, $event.target.value)" class="form-input w-36 py-1 text-xs" aria-label="{{ __('Delivery date') }}">
                                @if ($s->deliveryOverdue())<div class="text-xs font-semibold text-rose-700">{{ __('Overdue') }}</div>@endif
                            @else
                                <span dir="ltr">{{ $s->delivery_due_on?->toDateString() ?? '—' }}</span>
                            @endif
                        </td>
                        <td><x-status-badge :color="$s->delivery_status->color()">{{ $s->delivery_status->label() }}</x-status-badge></td>
                        <td class="whitespace-nowrap text-end">
                            @can('sales.deliver')
                                @if ($s->delivery_status === \App\Modules\Sales\Enums\DeliveryStatus::Pending)
                                    <button type="button" wire:click="markReady({{ $s->id }})" class="btn-secondary btn-sm">{{ __('Mark ready') }}</button>
                                @endif
                                @if ($s->awaitingDelivery())
                                    <button type="button" wire:click="startDelivery({{ $s->id }})" class="btn-primary btn-sm">{{ __('Deliver') }}</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-10 text-center text-slate-500">{{ __('No deliveries here.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $sales->links() }}</div>
    </div>

    <x-modal show="showDeliver" :title="__('Hand over to the customer')" max-width="max-w-lg">
        @if ($current)
            @php $currentDue = max(0, $current->balanceDue()); @endphp
            <form wire:submit="deliver" class="space-y-3">
                <div class="rounded-lg bg-slate-50 p-3 text-sm">
                    <div class="flex justify-between"><span class="text-slate-500">{{ __('Invoice') }}</span><span class="font-mono" dir="ltr">{{ $current->invoice_number }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">{{ __('Customer') }}</span><span>{{ $current->customer?->name ?? __('Walk-in customer') }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">{{ __('Total') }}</span><span>{{ money($current->total) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">{{ __('Paid') }}</span><span>{{ money($current->paid_amount - $current->refunded_amount) }}</span></div>
                    <div class="flex justify-between border-t border-slate-200 pt-1 font-semibold {{ $currentDue > 0 ? 'text-rose-700' : 'text-emerald-700' }}"><span>{{ __('Remaining') }}</span><span>{{ money($currentDue) }}</span></div>
                </div>
                @if ($currentDue > 0)
                    @can('payments.record')
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="form-label">{{ __('Amount collected now') }}</label>
                                <input wire:model="delivery.amount" inputmode="decimal" class="form-input" dir="ltr">
                                @error('delivery.amount') <p class="form-error">{{ $message }}</p> @enderror
                                @error('amount') <p class="form-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="form-label">{{ __('Payment method') }}</label>
                                <select wire:model="delivery.method" class="form-input">@foreach ($methods as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach</select>
                                @error('delivery.method') <p class="form-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label class="form-label">{{ __('Reference') }}</label>
                                <input wire:model="delivery.reference" class="form-input" dir="ltr" maxlength="100" placeholder="{{ __('Transfer number or sender phone') }}">
                            </div>
                        </div>
                    @endcan
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="delivery.allow_balance" class="rounded border-slate-300">
                        {{ __('Deliver even if part of the invoice stays unpaid (the customer owes it)') }}
                    </label>
                @endif
                @foreach (['balance', 'status', 'payments', 'method', 'uuid'] as $f) @error($f) <p class="form-error">{{ $message }}</p> @enderror @endforeach
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-secondary" @click="open = false">{{ __('Cancel') }}</button>
                    <button class="btn-primary" wire:loading.attr="disabled" wire:target="deliver"><x-icon name="check" class="size-4" />{{ __('Confirm delivery') }}</button>
                </div>
            </form>
        @endif
    </x-modal>
</div>
