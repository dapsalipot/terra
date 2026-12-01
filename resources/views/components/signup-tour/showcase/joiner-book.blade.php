{{-- Book your seat: a booking's money and how far it has come, in the booking page's own headings (reservations/show):
     "Request sent", then "You're confirmed", then "You're all set" once it is paid in full. All made up. --}}
<x-signup-tour.showcase name="joiner-book" :size="[24, 17.2]">
    <div class="tour-show-card is-book">
        <div class="tour-show-head">
            <small>Island Weekend · 2 seats · Sat 20 Mar</small>
            <b>PHP 7,800</b>
            <small>Paid straight to your host</small>
        </div>
        <div class="tour-show-tear"></div>
        <ol>
            @foreach(['Request sent', "You're confirmed", "You're all set"] as $state)
                <li><i><x-icon.check /></i> {{ $state }}</li>
            @endforeach
        </ol>
    </div>
</x-signup-tour.showcase>
