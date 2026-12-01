{{-- Run the trip: the host dashboard's counts and calendar (host/dashboard, weeks from Monday) beside one departure's
     bookings (host/roster). All made up. --}}
@php
    $days = collect(range(0, 34))->map(fn (int $n) => \Illuminate\Support\Carbon::create(2027, 3, 1)->addDays($n));
    $trips = ['03-13', '03-20', '03-28'];
@endphp
<x-signup-tour.window name="host-run" url="joinr.ph/host">
    <div class="tour-web-body is-run">
        <span><b class="tour-web-h1">Host dashboard</b><small>Welcome back, Trail Crew.</small></span>

        <div class="tour-web-counts">
            @foreach([['Confirmed guests', 18, 'across all schedules'], ['Payments to confirm', 1, 'joiners waiting on you'], ['Holds awaiting payment', 2, 'places reserved but unpaid']] as $i => [$label, $count, $note])
                <span @class(['tour-web-box', 'is-waiting' => $i === 1])><small>{{ $label }}</small><b>{{ $count }}</b><small>{{ $note }}</small></span>
            @endforeach
        </div>

        <div class="tour-web-cols is-run">
            <div class="tour-web-box tour-web-cal">
                <span class="tour-web-split">
                    <b>March 2027 · 3 trips</b>
                    <span class="tour-web-switch"><span class="is-on">Calendar</span><span>Event list</span></span>
                </span>
                <div class="tour-web-month">
                    @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                        <small>{{ $weekday }}</small>
                    @endforeach
                    @foreach($days as $day)
                        <span @class(['tour-web-day', 'is-out' => $day->month !== 3, 'is-trip' => in_array($day->format('m-d'), $trips, true)])><b>{{ $day->day }}</b></span>
                    @endforeach
                </div>
            </div>

            <div class="tour-web-box tour-web-roster">
                <b class="tour-web-h2">Island Weekend</b>
                <span class="tour-web-switch"><span class="is-on">Money</span><span>Manifest</span><span>Check-in</span></span>
                @foreach([['Ana S.', [['Fully paid', 'moss']]], ['Ben R.', [['Unpaid', 'ink'], ['New proof', 'terra']]], ['Carlo D.', [['Part paid', 'amber']]]] as [$name, $states])
                    <span class="tour-web-booker">
                        <b>{{ $name }}</b>
                        @foreach($states as [$state, $tone])
                            <i class="tour-web-badge is-{{ $tone }}">{{ $state }}</i>
                        @endforeach
                    </span>
                @endforeach
                <span class="tour-web-buttons">
                    <em class="tour-web-btn">Add guest</em>
                    <em class="tour-web-btn is-pine">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V5.5A1.5 1.5 0 0 1 5.5 4H8M16 4h2.5A1.5 1.5 0 0 1 20 5.5V8M20 16v2.5a1.5 1.5 0 0 1-1.5 1.5H16M8 20H5.5A1.5 1.5 0 0 1 4 18.5V16M4 12h16"/></svg>
                        Scan a pass
                    </em>
                </span>
            </div>
        </div>
    </div>
</x-signup-tour.window>
