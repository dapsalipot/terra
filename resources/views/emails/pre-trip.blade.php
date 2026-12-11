<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>{{ $tripTitle }} is tomorrow.</strong></p>

    <p>{{ $when }} · with {{ $hostName }}</p>

    <x-mail.spots :spots="$meetups" />

    @if($bring)
        <p>Bring: {{ implode(', ', $bring) }}</p>
    @endif

    @if($due > 0)
        <p style="color:#A8761F;"><strong>{{ $due }} is still to pay.</strong> Settle it with {{ $hostName }} before you go.</p>
    @endif

    <p><a href="{{ $hasPass ? $passUrl : $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">{{ $hasPass ? 'Open your pass' : 'Open your booking' }}</a></p>
</x-mail.layout>
