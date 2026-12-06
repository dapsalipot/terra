@props([
    // 'Y-m' => amount, oldest first.
    'data',
    'currency' => 'PHP',
    'label' => 'Received by month',
])

{{--
    A column chart drawn as SVG, with no library: one column a month, the figure of the month in its tooltip, and the same numbers as
    a table for a screen reader. The axis is rounded up to a figure a person would pick, so the tallest column never touches the top.
    The current month is the dark one; the rest are moss.
--}}
@php
    $w = 720; $h = 240; $left = 48; $top = 14; $bottom = 30;
    $peak = max(array_merge([0], array_values($data)));
    $mag = $peak > 0 ? 10 ** floor(log10($peak)) : 1;
    $max = $mag; foreach ([1, 2, 2.5, 5, 10] as $step) { if ($step * $mag >= $peak) { $max = $step * $mag; break; } }
    $short = fn ($n) => $n >= 1_000_000 ? rtrim(rtrim(number_format($n / 1_000_000, 1), '0'), '.').'M' : ($n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.').'k' : (string) (int) $n);
    $count = max(1, count($data));
    $slot = ($w - $left - 8) / $count;
    $bar = $slot * .58;
    $plot = $h - $top - $bottom;
    $last = array_key_last($data);
@endphp
<figure x-data x-init="$el.scrollLeft = $el.scrollWidth" class="-mx-1 overflow-x-auto px-1" tabindex="0" aria-label="{{ $label }}, scrolls sideways on a narrow screen">
    <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-auto w-full min-w-[34rem]" role="img" aria-label="{{ $label }}, last {{ count($data) }} months">
        @foreach([0, .25, .5, .75, 1] as $t)
            @php($y = $top + $plot * (1 - $t))
            <line x1="{{ $left }}" x2="{{ $w - 8 }}" y1="{{ $y }}" y2="{{ $y }}" stroke="#2C3826" stroke-opacity="{{ $t == 0 ? .3 : .09 }}"/>
            <text x="{{ $left - 8 }}" y="{{ $y + 4 }}" text-anchor="end" font-size="11" fill="#73706A">{{ $short($max * $t) }}</text>
        @endforeach
        @foreach($data as $key => $amount)
            @php($x = $left + $slot * $loop->index + ($slot - $bar) / 2)
            @php($bh = $max > 0 ? $plot * ($amount / $max) : 0)
            @php($date = \Illuminate\Support\Carbon::createFromFormat('Y-m', $key))
            <g>
                <title>{{ $date->format('F Y') }}: {{ $currency }} {{ number_format($amount) }}</title>
                <rect x="{{ $x }}" y="{{ $top + $plot - max($bh, $amount > 0 ? 2 : 0) }}" width="{{ $bar }}" height="{{ max($bh, $amount > 0 ? 2 : 0) }}" rx="3" fill="{{ $key === $last ? '#2C3826' : '#5E6B44' }}" fill-opacity="{{ $key === $last ? 1 : .72 }}"/>
                <text x="{{ $x + $bar / 2 }}" y="{{ $h - 10 }}" text-anchor="middle" font-size="11" fill="#73706A">{{ $date->format('M') }}</text>
            </g>
        @endforeach
    </svg>
    <table class="sr-only">
        <caption>{{ $label }}</caption>
        <thead><tr><th>Month</th><th>{{ $currency }} received</th></tr></thead>
        <tbody>@foreach($data as $key => $amount)<tr><td>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $key)->format('F Y') }}</td><td>{{ number_format($amount) }}</td></tr>@endforeach</tbody>
    </table>
</figure>
