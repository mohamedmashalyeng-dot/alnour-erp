<div>
    <x-page-header :title="__('Branch expenses')" :subtitle="__('What each branch spent, by category: rent, electricity, in-store expenses and the rest.')">
        <x-slot:actions>
            <x-export-menu />
            <a href="{{ route('expenses.index') }}" class="btn-secondary">{{ __('Expenses') }}</a>
            @can('expenses.create')<a href="{{ route('expenses.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" />{{ __('New expense') }}</a>@endcan
        </x-slot:actions>
    </x-page-header>

    @component('livewire.accounting.partials.filters', ['branch' => $branch, 'from' => $from, 'to' => $to, 'branchOptions' => $branchOptions, 'canAll' => $canAll])
        <label class="flex items-center gap-2 pb-2 text-sm">
            <input type="checkbox" wire:model.live="pending" class="rounded border-slate-300">
            {{ __('Include expenses awaiting approval') }}
        </label>
    @endcomponent

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('Total expenses')" :value="money($grand)" icon="receipt" tone="rose" />
        @foreach ($branches->take(3) as $b)
            <x-stat :label="$b->displayName()" :value="money($branchTotals[$b->id] ?? 0)" icon="building" />
        @endforeach
    </div>

    <div class="card mb-6">
        <div class="border-b border-slate-200 px-4 py-3 font-semibold">{{ __('By category and branch') }}</div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th>{{ __('Category') }}</th>
                    @foreach ($branches as $b)<th class="text-end">{{ $b->displayName() }}</th>@endforeach
                    @if ($branches->count() > 1)<th class="text-end">{{ __('Total') }}</th>@endif
                    <th class="text-end">%</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse ($categories as $cat)
                    @php $rowTotal = array_sum(array_column($matrix[$cat->id], 'total')); @endphp
                    <tr wire:key="cat-{{ $cat->id }}">
                        <td><button type="button" wire:click="drill({{ $cat->id }}, null)" class="font-medium text-brand-700 hover:underline">{{ $cat->displayName() }}</button></td>
                        @foreach ($branches as $b)
                            @php $cell = $matrix[$cat->id][$b->id] ?? null; @endphp
                            <td class="text-end">
                                @if ($cell)
                                    <button type="button" wire:click="drill({{ $cat->id }}, {{ $b->id }})" class="hover:underline">{{ money($cell['total']) }}</button>
                                    <div class="text-xs text-slate-400">{{ trans_choice('{1} :count entry|[2,*] :count entries', $cell['n'], ['count' => $cell['n']]) }}</div>
                                @else
                                    <span class="text-slate-300">—</span>
                                @endif
                            </td>
                        @endforeach
                        @if ($branches->count() > 1)<td class="text-end font-semibold">{{ money($rowTotal) }}</td>@endif
                        <td class="text-end text-xs text-slate-500" dir="ltr">{{ $grand > 0 ? number_format($rowTotal * 100 / $grand, 1) : '0.0' }}%</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $branches->count() + 3 }}" class="py-10 text-center text-slate-500">{{ __('No expenses in this period.') }}</td></tr>
                @endforelse
                </tbody>
                @if ($categories->isNotEmpty())
                    <tfoot><tr class="bg-slate-50 font-bold">
                        <td>{{ __('Total') }}</td>
                        @foreach ($branches as $b)<td class="text-end"><button type="button" wire:click="drill(null, {{ $b->id }})" class="hover:underline">{{ money($branchTotals[$b->id] ?? 0) }}</button></td>@endforeach
                        @if ($branches->count() > 1)<td class="text-end">{{ money($grand) }}</td>@endif
                        <td></td>
                    </tr></tfoot>
                @endif
            </table>
        </div>
    </div>

    @if (count($monthly) > 0)
        <div class="card mb-6">
            <div class="border-b border-slate-200 px-4 py-3 font-semibold">{{ __('By month') }}</div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr>
                        <th>{{ __('Month') }}</th>
                        @foreach ($branches as $b)<th class="text-end">{{ $b->displayName() }}</th>@endforeach
                        @if ($branches->count() > 1)<th class="text-end">{{ __('Total') }}</th>@endif
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach ($monthly as $ym => $row)
                        <tr>
                            <td dir="ltr" class="font-mono">{{ $ym }}</td>
                            @foreach ($branches as $b)<td class="text-end">{{ isset($row[$b->id]) ? money($row[$b->id]) : '—' }}</td>@endforeach
                            @if ($branches->count() > 1)<td class="text-end font-semibold">{{ money(array_sum($row)) }}</td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-3">
            <span class="font-semibold">{{ __('Expense details') }}</span>
            @if ($detailCategory)<x-status-badge color="sky">{{ $detailCategory->displayName() }}</x-status-badge>@endif
            @if ($detailBranchModel)<x-status-badge color="indigo">{{ $detailBranchModel->displayName() }}</x-status-badge>@endif
            @if ($detailCategory || $detailBranchModel)<button type="button" wire:click="drill(null, null)" class="text-xs text-rose-700 hover:underline">{{ __('Show all') }}</button>@endif
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Category') }}</th><th>{{ __('Description') }}</th><th>{{ __('Paid from') }}</th><th class="text-end">{{ __('Total') }}</th><th>{{ __('Status') }}</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse ($details as $e)
                    <tr wire:key="exp-{{ $e->id }}">
                        <td><a href="{{ route('expenses.show', $e) }}" class="font-mono text-xs text-brand-700" dir="ltr">{{ $e->number }}</a></td>
                        <td class="text-xs" dir="ltr">{{ $e->expense_date->format('Y-m-d') }}</td>
                        <td>{{ $e->branch->code }}</td>
                        <td>{{ $e->category->displayName() }}</td>
                        <td class="max-w-xs truncate">{{ $e->description }}</td>
                        <td class="text-xs">{{ $e->sourceLabel() }}@if ($e->cashRegister) <span class="text-slate-500">({{ $e->cashRegister->name }})</span>@endif</td>
                        <td class="text-end font-semibold">{{ money($e->total) }}</td>
                        <td><x-status-badge :color="['draft' => 'slate', 'submitted' => 'amber', 'approved' => 'emerald', 'rejected' => 'rose'][$e->status]">{{ __('expense.'.$e->status) }}</x-status-badge></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-slate-500">{{ __('No expenses found.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $details->links() }}</div>
    </div>
</div>
