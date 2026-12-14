<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>Your request to join {{ $tripTitle }} is with {{ Str::finish($hostName, '.') }}</strong></p>

    <p>{{ $when }} · {{ $seats }}</p>

    <p>Nothing to pay yet. {{ $hostName }} looks at every request; if nobody answers within {{ $holdHours }} {{ $holdHours === 1 ? 'hour' : 'hours' }} it lapses and the seats are released. You pay them directly once your seat is granted.</p>

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open your booking</a></p>

    <p style="font-size:13px; color:#8A857A;">
        Save that link — it is how you get back to this booking.
    </p>
</x-mail.layout>
