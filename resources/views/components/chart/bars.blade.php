@props([
    // [['label' => 'GCash', 'value' => 4200, 'of' => 6000 (optional: the full track, with `value` the part filled), 'note' => 'PHP 4,200', 'sub' => '3 payments'], …]
    'rows',
    // The bar that fills the track completely. Defaults to the biggest row.
    'max' => null,
])

{{-- Horizontal bars as plain markup: the label and figure are text beside each bar, so it reads without the colour. --}}
@php($top = $max ?? max(array_merge([0], collect($rows)->map(fn ($r) => $r['of'] ?? $r['value'])->all())) ?: 1)
<ul class="space-y-4">
    @foreach($rows as $row)
        @php($track = ($row['of'] ?? $row['value']) / $top * 100)
        @php($fill = ($row['of'] ?? 0) > 0 ? $row['value'] / $row['of'] * 100 : 100)
        <li>
            <div class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                <span class="min-w-0 break-words font-semibold">{{ $row['label'] }}</span>
                <span class="shrink-0 tabular-nums text-ink/80">{{ $row['note'] ?? number_format($row['value']) }}</span>
            </div>
            <div class="mt-1.5 h-2.5 rounded-full bg-ink/[.07]" aria-hidden="true">
                <div class="h-full rounded-full {{ isset($row['of']) ? 'bg-moss/35' : '' }}" style="width: {{ max($track, $row['value'] > 0 ? 2 : 0) }}%; {{ isset($row['of']) ? '' : 'background:#5E6B44' }}">
                    @if(isset($row['of']))<div class="h-full rounded-full bg-pine" style="width: {{ $fill }}%"></div>@endif
                </div>
            </div>
            @if(! empty($row['sub']))<p class="mt-1 text-[13px] text-ink-soft">{{ $row['sub'] }}</p>@endif
        </li>
    @endforeach
</ul>
