{{--
    Terms: the rules of using joinr.ph, in plain words. Written from how the site really works (it takes no cut and holds no money), so change it when
    the site changes: a payment inside the app, a fee, a new kind of account.
--}}
@php($contact = config('joinr.contact_email') ?: config('joinr.premium_email'))
@php($free = \App\Support\HostPlaceLimit::free())
@php($proofHours = \App\Support\PaymentTerms::describeHours(\App\Models\Trip::DEFAULT_PROOF_HOURS))

<x-legal title="Terms and conditions" updated="17 December 2026" :meta="\App\Support\PageMeta::legal('Terms and conditions', 'The rules for using joinr.ph as a host or a joiner, in plain words.')">
    <p>These are the rules for using joinr.ph. By creating an account, or by using the site, you agree to them and to our <a href="{{ route('privacy') }}">Privacy page</a>. If you do not agree, please do not use joinr.ph.</p>

    <h2>What joinr.ph is</h2>
    <p>joinr.ph is a place where hosts post group trips and joiners find and book them. We are a listing and booking tool. We are not the organiser of any trip, we are not a travel agency or tour operator, and we are not a party to the arrangement between a host and a joiner. That is between the two of them.</p>
    <p>joinr.ph takes no cut and holds no money. A joiner pays the host directly, outside the site, and the site only records what was said to be paid.</p>

    <h2>Your account</h2>
    <ul>
        <li>You must be 18 or over to have an account. A parent or guardian may book a place for a younger traveller.</li>
        <li>What you give us must be true and kept up to date, including the details of every traveller you book for.</li>
        <li>You are responsible for what happens on your account. Keep your sign-in safe, and tell us if you think someone else has it.</li>
        <li>You may close your account at any time in Settings.</li>
    </ul>

    <h2>Joining a trip</h2>
    <ul>
        <li>On a trip set to Automatic, your seat is yours the moment you book, and you then have the time shown on the trip (usually {{ $proofHours }}) to send proof of payment. If it does not arrive in time, the seat is released to others. On a trip where the host confirms first, you are only asking, and the seat is yours when the host accepts.</li>
        <li>You pay the host in one of the ways their trip page lists. Send the reference number from your payment and a screenshot of it as proof. Your QR pass appears once the host marks you as paid.</li>
        <li>Prices, what a trip includes, its meeting points, its cancellation and refund rules are the host's. Read them before you book. A refund, if one is due, is paid by the host to you, and the host records it on the site.</li>
        <li>Be on time, follow the host's and guide's instructions, and treat the group and the places you visit with respect.</li>
    </ul>

    <h2>Hosting trips</h2>
    <ul>
        <li>You are responsible for your trip: that it is described truthfully, that its price and inclusions are right, that it is safe, and that you have the permits, guides, insurance, and approvals from local authorities and communities that it needs.</li>
        <li>Give accurate payout accounts, check proofs of payment honestly, and mark someone paid only when you have the money.</li>
        <li>If you cancel a trip or a date, tell your joiners and refund what they have paid.</li>
        <li>The personal details joiners give you, such as IDs and emergency contacts, are for running that trip only. Do not share them, keep them longer than you need, or use them for anything else.</li>
        <li>Free accounts may list trips to {{ $free }} places at a time. Premium has no limit.</li>
    </ul>

    <h2>Outdoor trips carry risk</h2>
    <p>Hikes, water and travel can be dangerous. We do not inspect trips or check hosts, and we cannot promise any trip is safe or as described. Join only trips you are fit for, tell the host about health conditions that matter, and follow instructions on the day. You take part at your own risk.</p>

    <h2>Premium</h2>
    <ul>
        <li>joinr.ph has a free plan and Premium. What each includes is shown on the site and may change.</li>
        <li>Premium is arranged with us by email, or by a voucher link. A voucher link gives one account {{ \App\Models\PremiumVoucher::MONTHS }} months of free Premium, once. It cannot be exchanged for money, and it is for the person it was given to.</li>
        <li>We may end Premium on an account that breaks these terms.</li>
    </ul>

    <h2>What you post</h2>
    <p>Photos, descriptions, messages and reviews you post stay yours. You allow joinr.ph to show them on the site and in links to it, for as long as they are there. Post only what you have the right to post, keep reviews honest and about the trip, and do not post anyone's private details.</p>

    <h2>What is not allowed</h2>
    <ul>
        <li>Fake trips, fake bookings, or taking money for a trip you do not mean to run.</li>
        <li>Holding seats you do not mean to take, or getting round the limits on the site.</li>
        <li>Harassing, threatening or cheating anyone.</li>
        <li>Collecting information from the site by automated means, or trying to break into it.</li>
        <li>Anything against the law of the Philippines.</li>
    </ul>

    <h2>What we may do</h2>
    <p>To keep the site safe and fair, we may take a trip out of listings, hide a review, remove a place, or suspend or close an account, with or without warning, when we think these terms were broken. A suspended host cannot publish trips or run rosters, and their joiners keep access to their own bookings.</p>

    <h2>Our responsibility</h2>
    <p>We work to keep joinr.ph running and accurate, but it is provided as it is, and it may be down or wrong at times. As far as the law allows, joinr.ph is not responsible for what hosts or joiners do or fail to do, for trips, for money paid or not paid between them, or for injury, loss or delay on a trip. Nothing here limits any right you have under Philippine law that cannot be limited.</p>

    <h2>Changes</h2>
    <p>We may change these terms. If a change matters, we will say so on the site, and using joinr.ph after it means you accept it. The date at the top is the day they last changed.</p>

    <h2>The law that applies</h2>
    <p>These terms are governed by the laws of the Republic of the Philippines, and any dispute about them is for the courts of the Philippines.</p>

    <h2>Write to us</h2>
    @if($contact)
        <p>Questions about these terms: <a href="mailto:{{ $contact }}">{{ $contact }}</a>.</p>
    @else
        <p>Questions about these terms: use the contact details we publish on joinr.ph.</p>
    @endif
</x-legal>
