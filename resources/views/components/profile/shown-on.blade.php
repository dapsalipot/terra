@props([
    // The places that draw this detail: keys of App\Support\ProfileParts::PLACES.
    'on' => [],
    'label' => 'Shown on',
])

{{--
    Where a detail ends up, said next to the detail. A host edits a field without ever seeing the three places a joiner meets it
    (the page at joinr.ph/@handle, the card in the directory, the "Hosted by" box on a trip), so each field names them.
    Only the places that draw it are listed: "Not shown" is for the longer explanation under the editor.
--}}
<span {{ $attributes->class('inline-flex flex-wrap items-center gap-1.5') }}>
    <span class="text-xs text-ink-soft">{{ $label }}</span>
    @foreach($on as $place)
        <span class="inline-flex items-center gap-1 rounded-full bg-ink/[.06] px-2 py-0.5 text-xs font-semibold text-ink/75">
            <x-profile.place-icon :place="$place" />
            {{ \App\Support\ProfileParts::PLACES[$place] }}
        </span>
    @endforeach
</span>
