<x-mail.layout>
    <p>Hi {{ $name }},</p>

    <p>Here's your sign-in link. It works once and expires in 30 minutes.</p>

    <p><a href="{{ $url }}">Sign in to joinr.ph</a></p>

    <p>If you didn't ask for this, you can ignore this email — nobody can get into your account without the link.</p>
</x-mail.layout>
