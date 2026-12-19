<x-mail.layout>
    <p>Hi {{ $user->name }},</p>

    <p><strong>There are new dates for your wishlist.</strong></p>

    @foreach($rows as $row)
        <p style="margin:0 0 18px;">
            <a href="{{ $row['url'] }}" style="color:#2C3826; font-weight:600;">{{ $row['title'] }}</a><br>
            {{ $row['line'] }}<br>
            <span style="font-size:13px; color:#8A857A;">{{ $row['why'] }}</span>
        </p>
    @endforeach

    <p><a href="{{ route('my.trips') }}#wishlist" style="display:inline-block; background:#2C3826; color:#FBF9F4; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:600;">See your wishlist</a></p>

    <p style="font-size:13px;"><a href="{{ $offUrl }}" style="color:#8A857A;">Turn off these emails</a></p>
</x-mail.layout>
