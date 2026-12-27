<div>
    <x-page-header :title="__('Archive')" :subtitle="__('History imported from the old Excel sheets. Read-only: it is not counted in stock or accounts.')">
        <x-slot:actions><x-export-menu /></x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['invoice' => __('Old invoices'), 'delivery' => __('Deliveries'), 'expense' => __('Expenses'), 'supplier_withdrawal' => __('Supplier withdrawals'), 'lens_order' => __('Lens orders')] as $k => $label)
            @if (($counts[$k] ?? 0) > 0)
                <button wire:click="$set('kind', '{{ $k }}')" @class(['btn-sm', 'btn-primary' => $kind === $k, 'btn-secondary' => $kind !== $k])>
                    {{ $label }} <span class="opacity-70">{{ number_format($counts[$k]) }}</span>
                </button>
            @endif
        @endforeach
    </div>

    <div class="card">
        <div class="flex flex-wrap items-end gap-2 border-b border-slate-200 p-3">
            <div class="min-w-56 flex-1">
                <label class="form-label" for="ar-search">{{ __('Search') }}</label>
                <input id="ar-search" wire:model.live.debounce.400ms="search" type="search" class="form-input" placeholder="{{ __('Name, phone, invoice number or frame code') }}">
            </div>
            <div>
                <label class="form-label" for="ar-branch">{{ __('Branch') }}</label>
                <select id="ar-branch" wire:model.live="branch" class="form-input">
                    <option value="">{{ __('All branches') }}</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->displayName() }}@unless ($b->is_active) ({{ __('closed') }})@endunless</option>@endforeach
                </select>
            </div>
            <div><label class="form-label" for="ar-from">{{ __('From') }}</label><input id="ar-from" type="date" wire:model.live="from" class="form-input"></div>
            <div><label class="form-label" for="ar-to">{{ __('To') }}</label><input id="ar-to" type="date" wire:model.live="to" class="form-input"></div>
        </div>

        <div class="flex flex-wrap gap-x-6 gap-y-1 border-b border-slate-100 bg-slate-50/60 px-4 py-2.5 text-sm text-slate-600">
            <span>{{ __('Records') }}: <strong class="text-slate-900">{{ number_format($totals->n) }}</strong></span>
            @if ($totals->amount !== null)<span>{{ __('Total') }}: <strong class="text-slate-900">{{ money((int) $totals->amount) }}</strong></span>@endif
            @if ($totals->paid !== null)<span>{{ __('Paid') }}: <strong class="text-slate-900">{{ money((int) $totals->paid) }}</strong></span>@endif
            @if ($totals->first)<span dir="ltr">{{ $totals->first }} → {{ $totals->last }}</span>@endif
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>{{ __('Date') }}</th><th>{{ __('Branch') }}</th>
                    @if (in_array($kind, ['invoice', 'delivery'], true))
                        <th>{{ __('Invoice') }}</th><th>{{ __('Customer') }}</th>
                        @if ($kind === 'invoice')<th>{{ __('Operation') }}</th><th>{{ __('Frame code') }}</th><th>{{ __('Lenses') }}</th><th>{{ __('Prescription') }}</th>@endif
                        <th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Paid') }}</th>
                    @elseif ($kind === 'expense')
                        <th>{{ __('Details') }}</th><th>{{ __('Cash box') }}</th><th class="text-end">{{ __('Amount') }}</th>
                    @else
                        <th>{{ __('Supplier') }}</th><th>{{ __('Item') }}</th><th class="text-end">{{ __('Quantity') }}</th><th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Paid') }}</th>
                    @endif
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse ($records as $r)
                    <tr wire:key="lr-{{ $r->id }}">
                        <td dir="ltr" class="text-slate-600">{{ $r->occurred_on?->toDateString() ?? '—' }}</td>
                        <td class="text-slate-600">{{ $r->branch?->displayName() ?? '—' }}</td>
                        @if (in_array($kind, ['invoice', 'delivery'], true))
                            <td class="font-mono text-xs" dir="ltr">{{ $r->reference }}</td>
                            <td>
                                @if ($r->customer_id && auth()->user()->can('customers.view'))
                                    <a href="{{ route('customers.show', $r->customer_id) }}" class="font-medium text-brand-700 hover:underline">{{ $r->party_name }}</a>
                                @else
                                    <span class="font-medium">{{ $r->party_name ?? '—' }}</span>
                                @endif
                                @if ($r->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $r->phone }}</div>@endif
                            </td>
                            @if ($kind === 'invoice')
                                <td>{{ $r->operation }}</td>
                                <td class="font-mono text-xs" dir="ltr">{{ $r->frame_code }}</td>
                                <td>{{ $r->lenses }}@if ($r->lens_quality)<div class="text-xs text-slate-500">{{ $r->lens_quality }}</div>@endif</td>
                                <td class="max-w-56 truncate font-mono text-xs" dir="ltr" title="{{ $r->prescription_text }}">{{ $r->prescription_text }}</td>
                            @endif
                            <td class="text-end">{{ $r->amount !== null ? money($r->amount) : '—' }}</td>
                            <td class="text-end">{{ $r->paid !== null ? money($r->paid) : '—' }}</td>
                        @elseif ($kind === 'expense')
                            <td class="max-w-md whitespace-normal">{{ $r->details }}</td>
                            <td>{{ $r->payment_method }}</td>
                            <td class="text-end">{{ $r->amount !== null ? money($r->amount) : '—' }}</td>
                        @else
                            <td>{{ $r->supplier?->name ?? $r->party_name }}</td>
                            <td class="max-w-md whitespace-normal">{{ $r->operation }}@if ($r->details)<div class="text-xs text-slate-500">{{ $r->details }}</div>@endif</td>
                            <td class="text-end">{{ $r->quantity !== null ? rtrim(rtrim((string) $r->quantity, '0'), '.') : '—' }}</td>
                            <td class="text-end">{{ $r->amount !== null ? money($r->amount) : '—' }}</td>
                            <td class="text-end">{{ $r->paid !== null ? money($r->paid) : '—' }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="10" class="py-8 text-center text-slate-500">{{ __('No records match your search.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $records->links() }}</div>
</div>
