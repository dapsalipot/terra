{{-- Fill your seats: a full departure, who can see the trip, and the email the waitlist gets when a seat opens
     (Mail/SeatOpenedMail). All made up. --}}
<x-signup-tour.showcase name="host-seats" :size="[26, 16.4]">
    <div class="tour-show-card is-seats">
        <div class="tour-show-top">
            <b>Ridge Traverse</b>
            <small>13–14 Mar</small>
        </div>
        <div class="tour-show-seats">@foreach(range(1, 12) as $seat)<i></i>@endforeach</div>
        <p class="tour-show-booked"><b>12 of 12</b> booked · <em>Full</em></p>
        <p class="tour-show-who">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2.8 12S6.2 6 12 6s9.2 6 9.2 6-3.4 6-9.2 6-9.2-6-9.2-6z"/><circle cx="12" cy="12" r="2.6"/></svg>
            {{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::FOLLOWERS] }} for {{ \App\Support\Visibility::WINDOWS['3d'][1] }}
        </p>
        <div class="tour-show-mail">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5.5" width="17" height="13" rx="2.5"/><path d="M4 7l8 6 8-6"/></svg>
            <span>
                <small>The waitlist's email when a seat opens</small>
                <b>A seat opened on Ridge Traverse</b>
            </span>
        </div>
    </div>
</x-signup-tour.showcase>
