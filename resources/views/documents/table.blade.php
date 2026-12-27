@php($rtl = app()->getLocale() === 'ar')
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: dejavusans; font-size: 8.5pt; color: #1e293b; }
        h1 { font-size: 14pt; color: #a84b08; margin: 0 0 4px; }
        .meta { color: #64748b; font-size: 8pt; margin-bottom: 2px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { background: #14171c; color: #fff; padding: 4px; text-align: {{ $rtl ? 'right' : 'left' }}; }
        td { padding: 3px 4px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: {{ $rtl ? 'left' : 'right' }}; }
        .total td { font-weight: bold; background: #f1f5f9; border-top: 1px solid #94a3b8; }
        .foot { margin-top: 8px; color: #94a3b8; font-size: 7pt; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    @if (! empty($company))<div class="meta">{{ $company }}</div>@endif
    @foreach ($meta as $line)<div class="meta">{{ $line }}</div>@endforeach
    <table>
        <thead><tr>@foreach ($headings as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach ($rows as $row)
            <tr>@foreach ($row as $i => $c)<td @class(['num' => $numeric[$i] ?? false])>{{ $c }}</td>@endforeach</tr>
        @endforeach
        @if ($totals)
            <tr class="total">@foreach ($totals as $i => $c)<td @class(['num' => $numeric[$i] ?? false])>{{ $c }}</td>@endforeach</tr>
        @endif
        </tbody>
    </table>
    <div class="foot">{{ count($rows) }} {{ __('rows') }} — {{ $printedAt }}</div>
</body>
</html>
