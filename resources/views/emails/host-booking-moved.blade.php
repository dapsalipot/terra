<x-mail.layout :footer="'You are getting this because you host '.$tripTitle.' on joinr.ph.'">
    <p>Hi {{ $hostName }},</p>

    <p><strong>{{ $joiner }} moved to {{ $when }} on {{ $tripTitle }}.</strong></p>

    @if($was)
        <p>Their booking was on {{ $was }}. {{ $seats }} moved with it, with what they have paid and their passes.</p>
    @else
        <p>{{ $seats }} moved with the booking, with what they have paid and their passes.</p>
    @endif

    @if($reason)
        <p style="background:#F5F1E6; border-left:3px solid #6B7A4B; padding:12px 14px; margin:16px 0;">{{ $reason }}</p>
    @endif

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open the roster</a></p>
</x-mail.layout>
