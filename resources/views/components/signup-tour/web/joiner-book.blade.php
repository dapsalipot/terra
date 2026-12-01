{{-- Book your seat: a confirmed booking for two as the booking page shows it (reservations/show): the pay-by date, where
     to pay the host, the proof to send, and the travellers. The page hides cancelling once a seat is confirmed. All made
     up, and the account number is one no bank gives out. --}}
<x-signup-tour.window name="joiner-book" url="joinr.ph/r/your-booking">
    <x-signup-tour.web.nav on="Your trips" />
    <div class="tour-web-body">
        <div class="tour-web-cols is-book">
            <div class="tour-web-stack">
                <span><b class="tour-web-h1">You're confirmed</b><small>Your seat on 20 Mar is held. Pay by <b>13 Mar, 6:00pm</b>.</small></span>

                <div class="tour-web-box tour-web-pay">
                    <span><b class="tour-web-h2">Send PHP 7,800</b><small>20 Mar · 2 guests</small></span>
                    <small class="tour-web-label">How are you paying?</small>
                    <span class="tour-web-method">
                        <i class="radio"></i>
                        <i class="tile">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10h16M12 4l8 4H4zM6 10v8M10 10v8M14 10v8M18 10v8M4 20h16"/></svg>
                        </i>
                        <span><b>Bank transfer</b><small>0000 0000 0000</small><small>Trail Crew</small></span>
                    </span>
                    <span class="tour-web-fields">
                        <span><small>Reference number</small><i class="tour-web-input"></i></span>
                        <span>
                            <small>Screenshot</small>
                            <i class="tour-web-input is-upload">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V5M7.5 9.5L12 5l4.5 4.5M5 19h14"/></svg>
                            </i>
                        </span>
                    </span>
                    <em class="tour-web-btn is-solid is-wide">Submit payment</em>
                </div>
            </div>

            <div class="tour-web-stack">
                <div class="tour-web-box tour-web-booking">
                    <span><b class="tour-web-h2">Island Weekend</b><small>Hidden Coves · Philippines</small><small>Sat, 20 Mar</small></span>
                    <span class="tour-web-hostline"><i class="tour-web-avatar is-pine">TC</i><span><b>Trail Crew</b> · Your host</span></span>
                    <span class="tour-web-money">
                        <span>PHP 3,900 × 2 seats <b>PHP 7,800</b></span>
                        <span>Paid so far <b>PHP 0</b></span>
                        <span>Still to pay <b class="is-due">PHP 7,800</b></span>
                    </span>
                </div>

                <div class="tour-web-box tour-web-people">
                    <span><b>Who's going</b><small>2 seats</small></span>
                    @foreach([['Ana S.', true], ['Ben R.', false]] as $i => [$name, $you])
                        <span>
                            <i class="no">{{ $i + 1 }}</i>
                            <b>{{ $name }}</b>
                            @if($you)<i class="you">you</i>@endif
                            <em>Edit</em>
                            <em>Remove</em>
                        </span>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-signup-tour.window>
