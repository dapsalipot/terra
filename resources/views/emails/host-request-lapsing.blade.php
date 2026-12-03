<x-mail.layout :footer="'You are getting this because you host '.$tripTitle.' on joinr.ph.'">
    <p>Hi {{ $hostName }},</p>

    <p><strong>{{ $joiner }} asked to join {{ $tripTitle }}</strong> ({{ $when }} · {{ $seats }}) and has had no answer. The request lapses in about {{ $remaining }}. Confirm the seat or cancel the booking on the roster before then; if you do neither, the seats go back on sale and {{ $joiner }} is told the request lapsed.</p>

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open the roster</a></p>
</x-mail.layout>
