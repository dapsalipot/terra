<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>{{ $hostName }} has refunded {{ $refund }}.</strong></p>

    <p>Marked sent on {{ $refundedOn }}. It should be with you already.</p>

    @if(filled($refundNote))
        <p style="background:#FBEDE7; border-left:3px solid #BC4B26; padding:12px 14px; margin:16px 0;">{{ $refundNote }}</p>
    @endif

    <p>If it has not arrived, ask {{ $hostName }} — the transfer is between the two of you.</p>

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open your booking</a></p>
</x-mail.layout>
