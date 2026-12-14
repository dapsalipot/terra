<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>Your receipt is with {{ Str::finish($hostName, '.') }}</strong></p>

    @if($receiptLine)
        <p>{{ $receiptLine }}</p>
    @endif

    <p>They check it against their own records, then record your payment. @if($passPending)You will get your check-in pass as soon as they do — nothing more to do now.@else Nothing more to do now.@endif</p>

    <p><a href="{{ $url }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open your booking</a></p>
</x-mail.layout>
