@php use App\Modules\Optical\Support\Diopter; @endphp
{{--
    Customer file on the sale screen. Variables: $panelCustomer, $panelTotals, $panelSales, $panelRx, $panelLegacy,
    $showExam, $canAddExam, $prescriptionId (optional). Wire actions (openExam, saveExam, closeExam) belong to the host component.
--}}
@if ($panelCustomer)
    <div x-data="{ open: true }" class="rounded-lg border border-slate-200 text-sm">
        <button type="button" @click="open = !open" class="flex w-full items-center justify-between px-3 py-2 text-start font-semibold">
            <span>{{ __('Customer file') }}</span>
            <span class="text-xs font-normal text-brand-700" x-text="open ? '{{ __('Hide') }}' : '{{ __('Show') }}'"></span>
        </button>

        <div x-show="open" x-cloak class="space-y-3 border-t border-slate-200 p-3">
            <dl class="grid grid-cols-2 gap-x-3 gap-y-1">
                <div><dt class="text-xs text-slate-500">{{ __('Phone') }}</dt><dd dir="ltr" class="text-start">{{ $panelCustomer->phone ?: '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('Email') }}</dt><dd dir="ltr" class="truncate text-start">{{ $panelCustomer->email ?: '—' }}</dd></div>
                <div class="col-span-2"><dt class="text-xs text-slate-500">{{ __('Address') }}</dt><dd>{{ $panelCustomer->address ?: '—' }}</dd></div>
                @if ($panelCustomer->notes)<div class="col-span-2"><dt class="text-xs text-slate-500">{{ __('Notes') }}</dt><dd>{{ $panelCustomer->notes }}</dd></div>@endif
            </dl>

            @if ($panelTotals)
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg bg-slate-50 p-2"><div class="text-xs text-slate-500">{{ __('Invoices') }}</div><div class="font-semibold">{{ number_format($panelTotals['invoices']) }}</div></div>
                    <div class="rounded-lg bg-slate-50 p-2"><div class="text-xs text-slate-500">{{ __('Total purchases') }}</div><div class="font-semibold">{{ money($panelTotals['purchases']) }}</div></div>
                    <div class="rounded-lg p-2 {{ $panelTotals['balance'] > 0 ? 'bg-rose-50 text-rose-700' : 'bg-slate-50' }}"><div class="text-xs {{ $panelTotals['balance'] > 0 ? '' : 'text-slate-500' }}">{{ __('Outstanding balance') }}</div><div class="font-semibold">{{ money(max(0, $panelTotals['balance'])) }}</div></div>
                </div>
            @endif

            {{-- Prescriptions --}}
            @can('prescriptions.view')
                <div>
                    <div class="mb-1 flex items-center justify-between">
                        <span class="font-semibold">{{ __('Prescriptions') }}</span>
                        @if ($canAddExam && ! $showExam)
                            <button type="button" wire:click="openExam" class="text-xs text-brand-700 hover:underline">+ {{ __('New eye exam') }}</button>
                        @endif
                    </div>

                    @if ($showExam)
                        <form wire:submit="saveExam" class="space-y-2 rounded-lg border border-brand-200 bg-brand-50/40 p-2">
                            <div class="table-wrap" dir="ltr">
                                <table class="table text-center text-xs">
                                    <thead><tr><th></th><th>SPH</th><th>CYL</th><th>AXIS</th><th>ADD</th></tr></thead>
                                    <tbody>
                                    @foreach (['od' => 'OD (R)', 'os' => 'OS (L)'] as $eye => $label)
                                        <tr>
                                            <th class="whitespace-nowrap">{{ $label }}</th>
                                            @foreach (['sph', 'cyl', 'axis', 'add'] as $f)
                                                <td>
                                                    <input wire:model="exam.{{ $eye }}_{{ $f }}" inputmode="decimal" class="form-input w-16 px-1 py-1 text-center font-mono" autocomplete="off">
                                                    @error("exam.{$eye}_{$f}") <p class="form-error whitespace-normal">{{ $message }}</p> @enderror
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="grid grid-cols-3 gap-2" dir="ltr">
                                <div><label class="form-label text-xs">PD</label><input wire:model="exam.pd" inputmode="decimal" class="form-input py-1" placeholder="63.0">@error('exam.pd') <p class="form-error">{{ $message }}</p> @enderror</div>
                                <div><label class="form-label text-xs">PD R</label><input wire:model="exam.pd_right" inputmode="decimal" class="form-input py-1">@error('exam.pd_right') <p class="form-error">{{ $message }}</p> @enderror</div>
                                <div><label class="form-label text-xs">PD L</label><input wire:model="exam.pd_left" inputmode="decimal" class="form-input py-1">@error('exam.pd_left') <p class="form-error">{{ $message }}</p> @enderror</div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div><label class="form-label text-xs">{{ __('Examiner') }}</label><input wire:model="exam.examiner_name" class="form-input py-1" maxlength="255"></div>
                                <div><label class="form-label text-xs">{{ __('Exam date') }}</label><input type="date" wire:model="exam.examined_on" max="{{ today()->toDateString() }}" class="form-input py-1"></div>
                            </div>
                            <textarea wire:model="exam.medical_notes" rows="1" maxlength="2000" class="form-input" placeholder="{{ __('Medical notes') }}"></textarea>
                            @error('exam.customer') <p class="form-error">{{ $message }}</p> @enderror
                            @error('exam.examined_on') <p class="form-error">{{ $message }}</p> @enderror
                            @error('exam.expires_on') <p class="form-error">{{ $message }}</p> @enderror
                            <div class="flex gap-2">
                                <button class="btn-primary btn-sm" wire:loading.attr="disabled" wire:target="saveExam">{{ __('Save prescription') }}</button>
                                <button type="button" wire:click="closeExam" class="btn-secondary btn-sm">{{ __('Cancel') }}</button>
                            </div>
                        </form>
                    @endif

                    @forelse ($panelRx as $rx)
                        @php $usable = $rx->isUsable(); @endphp
                        <div class="mt-2 rounded-lg border {{ ($prescriptionId ?? null) === $rx->id ? 'border-emerald-400 bg-emerald-50/50' : 'border-slate-200' }} p-2" wire:key="rx-{{ $rx->id }}">
                            <div class="flex flex-wrap items-center justify-between gap-1 text-xs">
                                <span><span class="font-mono" dir="ltr">{{ $rx->number }}</span> · <span dir="ltr">{{ $rx->examined_on->toDateString() }}</span> · {{ __('rx.'.$rx->type) }}</span>
                                @if ($rx->status === 'void')<x-status-badge color="rose">{{ __('Void') }}</x-status-badge>
                                @elseif (! $usable)<x-status-badge color="amber">{{ __('Expired') }}</x-status-badge>
                                @elseif (($prescriptionId ?? null) === $rx->id)<x-status-badge color="emerald">{{ __('Linked to this invoice') }}</x-status-badge>
                                @else<button type="button" wire:click="$set('prescriptionId', {{ $rx->id }})" class="text-brand-700 hover:underline">{{ __('Use for this invoice') }}</button>@endif
                            </div>
                            <div class="table-wrap mt-1" dir="ltr">
                                <table class="table text-center text-xs">
                                    <thead><tr><th></th><th>SPH</th><th>CYL</th><th>AXIS</th><th>ADD</th></tr></thead>
                                    <tbody>
                                    @foreach (['od' => 'OD (R)', 'os' => 'OS (L)'] as $eye => $label)
                                        <tr><th>{{ $label }}</th><td class="font-mono">{{ Diopter::format($rx->{$eye.'_sph'}) }}</td><td class="font-mono">{{ Diopter::format($rx->{$eye.'_cyl'}) }}</td>
                                            <td class="font-mono">{{ $rx->{$eye.'_axis'} ? $rx->{$eye.'_axis'}.'°' : '' }}</td><td class="font-mono">{{ Diopter::format($rx->{$eye.'_add'}) }}</td></tr>
                                    @endforeach
                                    </tbody>
                                </table>
                                <div class="mt-1 flex flex-wrap gap-4 text-xs">
                                    @if ($rx->pd)<span>PD: <b>{{ Diopter::formatTenths($rx->pd) }}</b></span>@endif
                                    @if ($rx->pd_right)<span>PD R/L: <b>{{ Diopter::formatTenths($rx->pd_right) }} / {{ Diopter::formatTenths($rx->pd_left) }}</b></span>@endif
                                    @if ($rx->cl_base_curve)<span>BC: <b>{{ Diopter::format($rx->cl_base_curve, false) }}</b></span><span>DIA: <b>{{ Diopter::format($rx->cl_diameter, false) }}</b></span>@endif
                                </div>
                            </div>
                            @if ($rx->medical_notes)<p class="mt-1 text-xs"><span class="text-slate-500">{{ __('Medical notes') }}:</span> {{ $rx->medical_notes }}</p>@endif
                        </div>
                    @empty
                        @unless ($showExam)<p class="text-xs text-slate-500">{{ __('No prescriptions yet.') }}</p>@endunless
                    @endforelse
                </div>
            @endcan

            {{-- Previous invoices --}}
            @if ($panelSales->isNotEmpty())
                <div>
                    <div class="mb-1 font-semibold">{{ __('Last invoices') }}</div>
                    <ul class="divide-y divide-slate-100 text-xs">
                        @foreach ($panelSales as $s)
                            <li class="flex items-center justify-between gap-2 py-1">
                                <a href="{{ route('sales.show', $s) }}" target="_blank" class="font-mono text-brand-700 hover:underline" dir="ltr">{{ $s->invoice_number }}</a>
                                <span class="text-slate-500" dir="ltr">{{ $s->sold_at?->format('Y-m-d') }}</span>
                                <span class="font-semibold">{{ money($s->total) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- History imported from the old sheets --}}
            @if ($panelLegacy->isNotEmpty())
                <div>
                    <div class="mb-1 font-semibold">{{ __('Old history') }}</div>
                    <ul class="divide-y divide-slate-100 text-xs">
                        @foreach ($panelLegacy as $r)
                            <li class="py-1">
                                <span class="text-slate-500" dir="ltr">{{ $r->occurred_on?->toDateString() }}</span>
                                {{ $r->operation }} {{ $r->lenses }} {{ $r->lens_quality }}
                                @if ($r->prescription_text)<span class="font-mono" dir="ltr">· {{ $r->prescription_text }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
@endif
