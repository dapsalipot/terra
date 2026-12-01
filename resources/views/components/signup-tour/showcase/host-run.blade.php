{{-- Run the trip: one departure's bookings, with the states the booking list shows (host/partials/roster-row). All made
     up. --}}
<x-signup-tour.showcase name="host-run" :size="[29, 18.6]">
    <div class="tour-show-card is-run">
        <div class="tour-show-head">
            <b>Island Weekend</b>
            <small>Sat 20 Mar · 3 bookings</small>
        </div>
        @foreach([['AS', 'Ana S.', 'Fully paid', 'moss'], ['BR', 'Ben R.', 'New proof', 'terra'], ['CD', 'Carlo D.', 'Part paid', 'amber']] as [$initials, $name, $state, $tone])
            <div class="tour-show-row">
                <i>{{ $initials }}</i>
                <b>{{ $name }}</b>
                <span class="tour-show-state is-{{ $tone }}">{{ $state }}</span>
            </div>
        @endforeach
    </div>
</x-signup-tour.showcase>
