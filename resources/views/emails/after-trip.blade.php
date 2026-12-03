<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>Thanks for joining {{ $hostName }} on {{ $tripTitle }}.</strong></p>

    @if($hasAccount)
        <p>How was it? A short review helps the next joiner know what to expect.</p>

        <p><a href="{{ $tripUrl }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Rate this trip</a></p>
    @else
        <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open your booking</a></p>
    @endif

    <p style="font-size:13px; color:#8A857A;">
        Want a picture of the trip to post? Open your booking and tap Share this trip.
    </p>
</x-mail.layout>
