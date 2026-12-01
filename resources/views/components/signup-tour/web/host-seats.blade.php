{{-- Fill your seats: a trip in the host's My trips (host/trips/index) with its share panel open (share-panel), who can
     see it, and the email the waitlist gets (SeatOpenedMail). All made up. The share panel links to the QR code rather
     than showing one, so there is nothing here to scan. --}}
@php($visibility = [
    \App\Support\Visibility::CATALOG[\App\Support\Visibility::PUBLIC],
    \App\Support\Visibility::CATALOG[\App\Support\Visibility::FOLLOWERS].' for '.\App\Support\Visibility::WINDOWS['3d'][1],
    \App\Support\Visibility::CATALOG[\App\Support\Visibility::LINK],
])
<x-signup-tour.window name="host-seats" url="joinr.ph/host/trips">
    <div class="tour-web-body is-seats">
        <span><b class="tour-web-h1">My trips</b><small>Each date is its own schedule, so you can price and run them differently.</small></span>

        <div class="tour-web-box tour-web-listing">
            <span class="tour-web-split">
                <b class="tour-web-h2">Ridge Traverse</b>
                <span class="tour-web-buttons"><em class="tour-web-btn">View</em><em class="tour-web-btn">Edit</em></span>
            </span>
            <span class="tour-web-listfacts">
                <span><small>When</small><b>Sat 13 Mar → 14 Mar</b></span>
                <span><small>Price</small><b>PHP 1,800 <i>per person</i></b></span>
                <span><small>Booked</small><b>12 of 12 <i class="tour-web-badge is-terra">Full</i></b><i class="tour-web-meter"></i></span>
            </span>
        </div>

        <div class="tour-web-cols is-seats">
            <div class="tour-web-box tour-web-share">
                <span class="tour-web-btn is-pine"><x-icon.share /> Share</span>
                <small>Link</small>
                <span class="tour-web-linkrow"><span>joinr.ph/t/ridge-traverse</span><em class="tour-web-btn is-pine">Copy</em></span>
                @foreach(['Share…', 'Facebook', 'Download QR code'] as $way)
                    <span class="tour-web-way">{{ $way }}</span>
                @endforeach
            </div>

            <div class="tour-web-stack">
                {{-- My trips' dropdown and its Apply button, drawn open --}}
                <div class="tour-web-visibility">
                    <span class="tour-web-split">
                        <span class="tour-web-select">
                            Who can see it
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M7 14l5-5 5 5"/></svg>
                        </span>
                        <em class="tour-web-btn">Apply</em>
                    </span>
                    <span class="tour-web-menu">
                        @foreach($visibility as $i => $choice)
                            <span @class(['is-chosen' => $i === 1])>{{ $choice }} @if($i === 1)<x-icon.check />@endif</span>
                        @endforeach
                    </span>
                </div>
                {{-- the email, in its own words (emails/seat-opened) --}}
                <div class="tour-web-box tour-web-mail">
                    <small>The waitlist's email when a seat opens</small>
                    <b>A seat opened on Ridge Traverse</b>
                    <small>Sat 13 Mar · led by Trail Crew</small>
                </div>
            </div>
        </div>
    </div>
</x-signup-tour.window>
