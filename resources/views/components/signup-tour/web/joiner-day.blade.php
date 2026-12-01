{{-- Trip day: My trips on its calendar (joiner/dashboard), the check-in pass and the chat's pinned message, which have
     pages of their own. All made up. --}}
@php
    // March 2027 as My trips draws it, weeks from Sunday: two weekend trips, and Holy Week's two holidays.
    $days = collect(range(-1, 33))->map(fn (int $n) => \Illuminate\Support\Carbon::create(2027, 3, 1)->addDays($n));
    $trips = ['03-13', '03-14', '03-20', '03-21'];
    $holidays = ['03-25' => 'Maundy Thursday', '03-26' => 'Good Friday'];
@endphp
<x-signup-tour.window name="joiner-day" url="joinr.ph/my-trips">
    <x-signup-tour.web.nav on="Your trips" />
    <div class="tour-web-body">
        <div class="tour-web-cols is-day">
            <div class="tour-web-stack">
                <span class="tour-web-split">
                    <span><b class="tour-web-kicker">Your calendar</b><small>2 bookings</small></span>
                    <span class="tour-web-switch"><span class="is-on">Calendar</span><span>Cards</span><span>List</span></span>
                </span>
                <div class="tour-web-box tour-web-cal">
                    <b>March 2027</b>
                    <div class="tour-web-month">
                        @foreach(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $weekday)
                            <small>{{ $weekday }}</small>
                        @endforeach
                        @foreach($days as $day)
                            <span @class(['tour-web-day', 'is-out' => $day->month !== 3, 'is-trip' => in_array($day->format('m-d'), $trips, true), 'is-holiday' => isset($holidays[$day->format('m-d')])])>
                                <b>{{ $day->day }}</b>
                                @isset($holidays[$day->format('m-d')])<small>{{ $holidays[$day->format('m-d')] }}</small>@endisset
                            </span>
                        @endforeach
                    </div>
                </div>
                <span class="tour-web-box tour-web-tile">
                    <x-icon.calendar />
                    <span><b>Add to your calendar</b><small>Downloads a file Google, Apple or Outlook can open.</small></span>
                </span>
            </div>

            <div class="tour-web-stack">
                <div class="tour-web-pass">
                    <small class="tour-web-kicker"><span class="is-brand">joinr.ph</span> check-in pass</small>
                    <b class="tour-web-h2">Ana Santos</b>
                    <span class="tour-web-facts">
                        @foreach(['Trip' => 'Island Weekend', 'Host' => 'Trail Crew', 'Departs' => 'Sat, 20 Mar', 'Meet at' => 'City terminal'] as $term => $value)
                            <span><small>{{ $term }}</small><b>{{ $value }}</b></span>
                        @endforeach
                    </span>
                    {{-- Squares laid out by hand, with none of a QR code's corner squares, so a phone camera finds nothing to scan. --}}
                    <span class="tour-web-code">
                        @foreach(str_split(implode('', ['1101011', '0110101', '1011100', '0100111', '1110010', '0011101', '1001011'])) as $square)
                            <span @class(['is-ink' => $square === '1'])></span>
                        @endforeach
                    </span>
                    <b class="tour-web-passno">0000 0000</b>
                    <small>Show this to Trail Crew at the meeting point</small>
                </div>
                <div class="tour-web-box tour-web-pinned">
                    <small><x-icon.pin /> Pinned by host</small>
                    <span>Meet at the terminal at 4 AM.</span>
                </div>
            </div>
        </div>
    </div>
</x-signup-tour.window>
