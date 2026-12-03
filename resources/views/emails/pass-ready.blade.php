<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p><strong>{{ $hostName }} recorded your payment — {{ $passes > 1 ? $passes.' check-in passes are' : 'your check-in pass is' }} ready.</strong></p>

    <p>
        {{ $when }}@if($meetup) · meeting at {{ $meetup }}@endif
    </p>

    @if($due > 0)
        <p style="color:#A8761F;"><strong>{{ $due }} is still to pay.</strong> You can send it from your booking page{{ $dueBy ? ' by '.$dueBy : '' }}.</p>
    @endif

    <p><a href="{{ $passUrl }}" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">Open your pass</a></p>

    <p style="font-size:13px; color:#8A857A;">
        Screenshot or print it — the trailhead may have no signal.
    </p>
</x-mail.layout>
