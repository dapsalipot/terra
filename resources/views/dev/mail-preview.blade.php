<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Booking emails (local preview)</title>
    <style>
        body { margin: 0; font: 14px/1.5 system-ui, sans-serif; color: #2b2b2b; background: #ece9e1; }
        main { max-width: 640px; margin: 0 auto; padding: 16px 0 64px; }
        h1 { font-size: 20px; margin: 0 12px 4px; }
        h2 { font-size: 15px; margin: 0 12px 2px; }
        p { margin: 0 12px 8px; }
        .muted { color: #6f6a5f; }
        nav { margin: 12px 12px 8px; display: flex; flex-direction: column; gap: 2px; }
        nav a { color: #2c3826; padding: 4px 8px; border-radius: 6px; text-decoration: none; }
        nav a[aria-current] { background: #2c3826; color: #fbf9f4; }
        section { margin-top: 28px; }
        .sample { background: #fbede7; border-left: 3px solid #bc4b26; padding: 6px 10px; }
        /* Starts short: a frame cannot report a height below its own, so the script below grows it to its email. */
        iframe { display: block; width: 100%; height: 160px; border: 0; background: #fff; }
    </style>
</head>
<body>
<main>
    <h1>Booking emails</h1>
    <p class="muted">Local only. Each email is drawn as it would be delivered; nothing is sent and nothing is saved.</p>

    @if($bookings->isEmpty())
        <p>No bookings yet. Make one on a trip's join form, then come back.</p>
    @else
        <nav aria-label="Bookings">
            @foreach($bookings as $listed)
                <a href="{{ route('dev.mail', ['reservation' => $listed->id]) }}" @if($listed->is($booking)) aria-current="page" @endif>
                    #{{ $listed->id }} · {{ $listed->displayName() }} · {{ $listed->departure?->trip?->title }} · {{ $listed->status }}
                </a>
            @endforeach
        </nav>

        @foreach($emails as $email)
            <section>
                <h2>{{ $email['subject'] }}</h2>
                <p class="muted">{{ $email['kind'] }} · to {{ $email['to'] ?: 'nobody (a walk-in with no address gets nothing)' }}</p>
                @if($email['sample'])
                    <p class="sample">Shown with sample figures: {{ $email['sample'] }}.</p>
                @endif
                {{-- Same origin so the frame can be sized to its email; no scripts, so the email cannot run any. --}}
                <iframe sandbox="allow-same-origin" title="{{ $email['subject'] }}" srcdoc="{{ $email['html'] }}"
                        onload="this.style.height = this.contentDocument.documentElement.scrollHeight + 'px'"></iframe>
            </section>
        @endforeach
    @endif
</main>
</body>
</html>
