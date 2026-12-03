<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>Your request for {{ $tripTitle }} lapses in about {{ $remaining }}.</strong></p>

    <p>{{ $hostName }} has not answered yet. If they do not, the seats are released and you can book again. Nothing to pay in the meantime — you pay them directly once your seat is granted.</p>

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open your booking</a></p>
</x-mail.layout>
