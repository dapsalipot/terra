<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>You're booked on {{ $tripTitle }}.</strong></p>

    <p>
        {{ $when }} · {{ $seats }}@if($meetup) · meeting at {{ $meetup }}@endif
    </p>

    @isset($meetups)<x-mail.spots :spots="$meetups" />@endisset

    @if($proofBy)
        <p style="background:#FBF3E2; border-left:3px solid #A8761F; padding:12px 14px; margin:16px 0;">
            <strong>Your seat is held until {{ $proofBy }}.</strong>
            Send proof of your {{ $payNow }} payment to {{ $hostName }} by then, or the seat is released for someone else.
        </p>

        <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Send proof of payment</a></p>
    @else
        <p>Nothing to pay before you go.</p>

        <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open your booking</a></p>
    @endif

    <p style="font-size:13px; color:#8A857A;">
        Save that link — it is how you get back to this booking.
    </p>

    {{-- The invite is attached; this is the way in for a client that ignores attachments. --}}
    <p style="font-size:13px; color:#8A857A;">
        A calendar invite is attached. If it did not land in your calendar,
        <a href="{{ $calendarUrl }}" style="color:#2C3826;">add the trip here</a>.
    </p>
</x-mail.layout>
