@props([
    'name' => '',
    // "DEC 2026": when they were last there.
    'when' => '',
    // A host scanned them in.
    'inked' => false,
    'tilt' => 0,
    // A ring still waiting for a place.
    'empty' => false,
])

{{--
    A passport stamp: a ring with the place and the month, leaning a little. It is drawn again, for the trip picture, by drawStamp() in
    resources/js/share-trip.js; keep the two looking alike. The words are decoration to a screen reader: whoever uses this says them.
--}}
@if($empty)
    <svg viewBox="0 0 120 120" aria-hidden="true" data-empty-stamp {{ $attributes->class('block h-auto w-full text-ink/25') }}>
        <circle cx="60" cy="60" r="56" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="6 6" />
    </svg>
@else
    @php
        $words = preg_split('/\s+/', mb_strtoupper(trim($name)));
        $lines = [implode(' ', $words)];

        // Two lines at most, broken where the longer one is shortest.
        if (count($words) > 1 && mb_strlen($lines[0]) > 9) {
            $lines = collect(range(1, count($words) - 1))
                ->map(fn (int $at) => [implode(' ', array_slice($words, 0, $at)), implode(' ', array_slice($words, $at))])
                ->sortBy(fn (array $pair) => max(mb_strlen($pair[0]), mb_strlen($pair[1])))
                ->first();
        }

        // Geist's capitals are about 0.68 of their size wide. A name too long even at the smallest size is squeezed to the ring.
        $longest = max(array_map('mb_strlen', $lines));
        $size = max(8, min(15, (int) floor(86 / (0.68 * $longest))));
        $squeeze = 0.68 * $size * $longest > 90;
        $top = count($lines) === 1 ? 58 : 58 - $size / 2;
    @endphp

    <svg viewBox="0 0 120 120" aria-hidden="true" data-stamp="{{ $inked ? 'inked' : 'plain' }}" {{ $attributes->class(['block h-auto w-full', 'text-terra' => $inked, 'text-pine' => ! $inked]) }} style="transform: rotate({{ (int) $tilt }}deg)">
        <circle cx="60" cy="60" r="56" fill="none" stroke="currentColor" stroke-width="3" />
        <circle cx="60" cy="60" r="50" fill="none" stroke="currentColor" stroke-width="1" />
        @foreach($lines as $i => $line)
            <text x="60" y="{{ $top + $i * ($size + 1) }}" text-anchor="middle" font-size="{{ $size }}" font-weight="700" fill="currentColor"
                  @if($squeeze) textLength="90" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
        @endforeach
        <text x="60" y="87" text-anchor="middle" font-size="9" font-weight="600" letter-spacing="1" fill="currentColor">{{ $when }}</text>
    </svg>
@endif
