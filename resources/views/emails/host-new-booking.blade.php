<x-mail.layout :footer="'You are getting this because you host '.$tripTitle.' on joinr.ph.'">
    <p>Hi {{ $hostName }},</p>

    <p><strong>{{ $joiner }} booked {{ $tripTitle }}.</strong></p>

    <p>{{ $when }} · {{ $seats }}</p>

    @if($proofBy)
        <p>The seat was confirmed automatically. They have until {{ $proofBy }} to send proof of payment; if none comes, the seat is released and goes back on sale. You will get an email when a proof arrives.</p>
    @else
        <p>The seat was confirmed automatically. There is nothing for them to pay.</p>
    @endif

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open the roster</a></p>
</x-mail.layout>
