{{-- Trip day: the check-in pass (components/check-in-pass). All made up. --}}
<x-signup-tour.showcase name="joiner-day" :size="[25, 19.6]">
    <div class="tour-show-card is-day">
        <div class="tour-show-head">
            <p class="tour-show-kicker"><span>joinr.ph</span> check-in pass</p>
            <b>Ana Santos</b>
        </div>
        <div class="tour-show-facts">
            @foreach(['Trip' => 'Island Weekend', 'Departs' => 'Sat 20 Mar', 'Host' => 'Trail Crew', 'Meet at' => 'City terminal'] as $term => $value)
                <span>
                    <small>{{ $term }}</small>
                    <b>{{ $value }}</b>
                </span>
            @endforeach
        </div>
        <div class="tour-show-tear"></div>
        <div class="tour-show-foot">
            {{-- Squares laid out by hand, with none of a QR code's corner squares, so a phone camera finds nothing to scan. --}}
            <span class="tour-show-code">
                @foreach(str_split(implode('', ['1101011', '0110101', '1011100', '0100111', '1110010', '0011101', '1001011'])) as $square)
                    <i @class(['is-ink' => $square === '1'])></i>
                @endforeach
            </span>
            <small>Show this to Trail Crew at the meeting point</small>
        </div>
    </div>
</x-signup-tour.showcase>
