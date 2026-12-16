<x-mail.layout>
    <p>Hi {{ $name }},</p>

    @if($approved)
        <p><strong>Your ID is checked.</strong></p>
        <p>Joiners now see that next to your payout accounts. Changing where money is sent removes it until it is checked again.</p>
    @else
        <p><strong>We could not approve your ID check.</strong></p>
        <p style="background:#FBEDE7; border-left:3px solid #BC4B26; padding:12px 14px; margin:16px 0;">{{ $reason }}</p>
        <p>We deleted the photos you sent. You can send them again.</p>
    @endif

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Your payout accounts</a></p>
</x-mail.layout>
