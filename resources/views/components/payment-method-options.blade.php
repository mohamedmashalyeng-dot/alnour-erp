{{-- <option>s of the payment methods for a form: "tender" (receive / pay) or "refund". --}}
@props(['for' => 'tender'])
@php
    $methods = $for === 'refund' ? \App\Modules\Payments\Enums\PaymentMethod::refundable() : \App\Modules\Payments\Enums\PaymentMethod::tender();
@endphp
@foreach ($methods as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach
