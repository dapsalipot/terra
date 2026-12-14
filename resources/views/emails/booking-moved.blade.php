<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>Your booking on {{ $tripTitle }} moved to {{ $when }}.</strong></p>

    @if($was)
        <p>It was on {{ $was }}. Your {{ $seats }}, what you have paid and your passes stay as they were.</p>
    @else
        <p>Your {{ $seats }}, what you have paid and your passes stay as they were.</p>
    @endif

    @if($reason)
        <p style="background:#F5F1E6; border-left:3px solid #6B7A4B; padding:12px 14px; margin:16px 0;">{{ $reason }}</p>
    @endif

    <p>If the new date does not work for you, talk to {{ Str::finish($hostName, '.') }}</p>

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">See your booking</a></p>
</x-mail.layout>
