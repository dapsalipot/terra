@props([
    'title',
    // Where this page sits, outermost first: [[label, href], …]. Empty on a top-level page.
    'crumbs' => [],
    // The words under the title. Pass them as the slot's text, or as this prop.
    'sub' => null,
    // The line under the title smaller and in the muted grey, for a console whose cards carry their own descriptions (the admin's).
    'quiet' => false,
])

{{--
    The top of every console page: where you are, what this is, what you can do here.

    Pages used to open with a bare title, so a host three levels down (roster → edit → a day) had no way
    back that was not the browser's, and the only way to know where they were was to remember how they
    got there. The trail is that answer. On a phone it folds to its last step, one 44px "back to Trips"
    link, because a four-word trail does not fit a 375px column and a back link is what a thumb wants.

    Actions go in the `actions` slot and sit level with the title; on a phone they drop below it so the
    title is never squeezed to a word a line.
--}}
<header {{ $attributes->class('mb-7') }}>
    @if(count($crumbs))
        @php($parent = end($crumbs))
        <nav aria-label="Breadcrumb" class="mb-2">
            {{-- Phone: only the step above. --}}
            <a href="{{ $parent[1] }}" wire:navigate
               class="md:hidden -ml-2 inline-flex items-center gap-1 min-h-[44px] px-2 rounded-lg text-sm font-semibold text-ink/70 hover:text-ink">
                <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 6l-6 6 6 6"/></svg>
                {{ $parent[0] }}
            </a>
            {{-- Desktop: the whole trail. --}}
            <ol class="hidden md:flex flex-wrap items-center gap-x-1 text-sm text-ink/65">
                @foreach($crumbs as [$label, $href])
                    <li class="inline-flex items-center gap-1">
                        {{-- Padding with an equal negative margin: a 44px target that takes no more room than the word. --}}
                        <a href="{{ $href }}" wire:navigate class="-my-3 inline-block py-3 font-semibold underline-offset-4 hover:text-ink hover:underline">{{ $label }}</a>
                        <svg viewBox="0 0 24 24" class="w-3.5 h-3.5 text-ink/40" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 6l6 6-6 6"/></svg>
                    </li>
                @endforeach
                <li class="font-semibold text-ink/80" aria-current="page">{{ $title }}</li>
            </ol>
        </nav>
    @endif

    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
        <div class="min-w-0">
            <h1 class="tracking-tight font-semibold text-3xl leading-tight">{{ $title }}</h1>
            @php($subtitle = trim((string) $slot) !== '' ? $slot : $sub)
            @if($subtitle)
                <p @class(['mt-1.5 max-w-2xl', 'text-sm text-ink-soft' => $quiet, 'text-ink/65' => ! $quiet])>{{ $subtitle }}</p>
            @endif
        </div>

        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>
</header>
