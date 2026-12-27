{{-- Customer measurements (prescription) printed on invoices and receipts. Medical notes are never printed. --}}
@php use App\Modules\Optical\Support\Diopter; @endphp
@php($small = $small ?? false)
<div style="{{ $small ? 'font-size:10px' : 'font-size:10pt' }}">
    <div class="muted"><b>{{ __('Prescription') }}</b> {{ $rx->number }} — {{ $sale->customer?->name }} —<span dir="ltr">{{ $rx->examined_on->toDateString() }}</span></div>
    <table dir="ltr" style="width:100%;border-collapse:collapse;text-align:center;margin-top:2px">
        <thead><tr style="border-bottom:1px solid #94a3b8"><th></th><th>SPH</th><th>CYL</th><th>AXIS</th><th>ADD</th></tr></thead>
        <tbody>
        @foreach (['od' => 'OD (R)', 'os' => 'OS (L)'] as $eye => $label)
            <tr>
                <th style="text-align:left">{{ $label }}</th>
                <td>{{ Diopter::format($rx->{$eye.'_sph'}) }}</td>
                <td>{{ Diopter::format($rx->{$eye.'_cyl'}) }}</td>
                <td>{{ $rx->{$eye.'_axis'} ? $rx->{$eye.'_axis'}.'°' : '' }}</td>
                <td>{{ Diopter::format($rx->{$eye.'_add'}) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div dir="ltr" style="margin-top:2px">
        @if ($rx->pd)PD: <b>{{ Diopter::formatTenths($rx->pd) }}</b> mm @endif
        @if ($rx->pd_right)PD R/L: <b>{{ Diopter::formatTenths($rx->pd_right) }} / {{ Diopter::formatTenths($rx->pd_left) }}</b> mm @endif
        @if ($rx->cl_base_curve)BC: <b>{{ Diopter::format($rx->cl_base_curve, false) }}</b> DIA: <b>{{ Diopter::format($rx->cl_diameter, false) }}</b>@endif
    </div>
</div>
