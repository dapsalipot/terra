{{--
    Privacy: what joinr.ph keeps about people and why, in plain words. Written from what the site really does, so change it when the site changes:
    a new thing kept, a new company that handles it, a new cookie. The visit counting paragraph describes App\Http\Middleware\TrackVisit.
--}}
@php($contact = config('joinr.contact_email') ?: config('joinr.premium_email'))

<x-legal title="Privacy" updated="20 December 2026" :meta="\App\Support\PageMeta::legal('Privacy', 'What joinr.ph keeps about you, why, who sees it, and how to ask us to change or remove it.')">
    <p>This page says what joinr.ph keeps about the people who use it, why, and what you can do about it. We follow the Data Privacy Act of 2012 (Republic Act 10173) of the Philippines. We have written it in plain words on purpose. If something here is unclear, write to us.</p>

    <h2>What we keep</h2>
    <ul>
        <li><strong>Your account.</strong> Your name, email address and a handle. If you sign in with a password we keep it scrambled, never as you typed it. If you sign in with Google or Facebook, we receive your name and email from them and nothing else.</li>
        <li><strong>A booking.</strong> Your mobile number, and for each traveller their name, birthday and gender, and an email or number if you give one. An emergency contact for each traveller. A photo of an ID, only on a trip whose host asks for one. Proof of payment you send: a reference number and a screenshot of the payment.</li>
        <li><strong>If you host.</strong> Your page (photo, bio and tags), your trips, your pickup and drop-off points, and the payout accounts you choose to show joiners.</li>
        <li><strong>What you write.</strong> Messages in a trip's group chat, and reviews you leave.</li>
        <li><strong>Your settings.</strong> Saved emergency contacts, a draft of a trip you are writing, and a private link that feeds your trips to your calendar.</li>
        <li><strong>Your wishlist.</strong> The places and provinces you save, which new trip dates we have told you about, and whether you want the alert emails.</li>
        <li><strong>Counts of visits.</strong> See below.</li>
    </ul>

    <h2>How we count visits</h2>
    <p>We count how many people open joinr.ph, so we know whether it is being used. We do this without keeping who they are.</p>
    <ul>
        <li>The counts hold no IP address. They use no cookie of their own and no tracking tool from another company.</li>
        <li>For each visit we make an anonymous code from your address and browser, mixed with the date and a secret only we hold. It cannot be turned back into your address, and it is a different code the next day, so nobody is followed from one day to the next.</li>
        <li>For each code we keep the day and how many pages it opened. Nothing else about what you looked at.</li>
        <li>If you are signed in, we also note which account it was, so we can say how many different accounts came in a week. That is the only way a count is tied to a person.</li>
        <li>Search engines, link previews and our own staff are left out.</li>
    </ul>
    <p>Separately from the counts, like any website, the server sees your address while you use the site. It is held with your session to keep you signed in and to slow down abuse, and it goes when the session ends.</p>

    <h2>Why we use it</h2>
    <ul>
        <li>To run the site: show trips, take bookings, send the emails about them, and keep the check-in passes.</li>
        <li>To tell you when there are new dates for somewhere you saved or from a host you follow, on the site and by email. Every alert email has a link to turn them off.</li>
        <li>To let a host run their trip: they see who is coming, how to reach them, and who to call in an emergency.</li>
        <li>To keep the site safe and fair: moderating reviews and places, and stopping fraud and misuse.</li>
        <li>To count how the site is used, as above.</li>
    </ul>
    <p>We do not sell your information, and we do not show advertising.</p>

    <h2>Who sees it</h2>
    <ul>
        <li><strong>The host of a trip you book</strong> sees the details of your booking: the travellers, mobile number, emergency contacts, any photo ID, and your proof of payment. They need them to run the trip. Hosts agree to use them for that and for nothing else.</li>
        <li><strong>Other people on the site</strong> see what you choose to show: your name in a trip's chat, and your reviews. Your ID photos, payment proof and emergency contacts are never shown to other joiners.</li>
        <li><strong>Companies that help us run joinr.ph:</strong> the services that host the site and deliver its emails, Google, which shows the maps (see Cookies), and Google or Facebook if you sign in with them. They handle your information only to do that work for us.</li>
        <li><strong>Authorities,</strong> when the law requires it.</li>
    </ul>

    <h2>Cookies</h2>
    <p>We use only the cookies the site needs to work: one that keeps your visit together and keeps you signed in, one that protects forms from being sent by someone else, and, if you ask to be remembered, one that keeps you signed in on that device. We add no advertising or tracking cookies of our own.</p>
    <p>Pages that show a map (a trip's pickup and drop-off points, your booking, and the pin search hosts use) load it from Google. These maps are shown by Google, which sees your address and may set its own cookies. A page with no map sets none.</p>

    <h2>How long we keep it</h2>
    <p>We keep your account for as long as you have one. You can delete it yourself in Settings, and your account is then removed. A host may keep their own record of a trip you joined, such as who paid, and we may keep what the law or a dispute requires. Visit counts hold no names, and the codes in them cannot be linked to you after the day they were made.</p>

    <h2>Keeping it safe</h2>
    <p>Photo IDs and proof of payment are kept private. Through the site they can be opened only by you (or whoever holds your booking link) and the host of that trip, and by no one else. We use reasonable technical and organisational measures to protect your information. No website can promise perfect security, so please use a password you do not use anywhere else, or sign in with an email link.</p>

    <h2>Your rights</h2>
    <p>Under the Data Privacy Act you may ask to see what we keep about you, to correct it, to object to how we use it, to have it blocked or removed, and to receive a copy of it. You may also ask for compensation if you were harmed by misuse of your data. Most of this you can do yourself in Settings and on your bookings. For the rest, write to us.</p>
    <p>If you think we have handled your information wrongly and we have not put it right, you may complain to the National Privacy Commission (privacy.gov.ph).</p>

    <h2>Who may use joinr.ph</h2>
    <p>Accounts are for people 18 and over. A parent or guardian may book a place for a traveller under 18, and in that case they give us the traveller's details and agree to this page for them.</p>

    <h2>Changes</h2>
    <p>If we change this page in a way that matters, we will say so on the site. The date at the top is the day it last changed.</p>

    <h2>Write to us</h2>
    @if($contact)
        <p>Questions about your information, or a request to see, correct or remove it: <a href="mailto:{{ $contact }}">{{ $contact }}</a>.</p>
    @else
        <p>Questions about your information, or a request to see, correct or remove it: use the contact details we publish on joinr.ph.</p>
    @endif
</x-legal>
