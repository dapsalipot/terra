<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>Send your proof of payment for {{ $tripTitle }} within about {{ $remaining }}.</strong></p>

    <p>
        {{ $hostName }} has not had a receipt from you yet. Without one by {{ $proofBy }} your seat is released and you would have to book again, if there is still room.
    </p>

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Send proof of payment</a></p>
</x-mail.layout>
