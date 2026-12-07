@props([
    'title',
    // Where this page sits, outermost first: [[label, href], …]. Empty on a top-level page.
    'crumbs' => [],
    // The words under the title. Pass them as the slot's text, or as this prop.
    'sub' => null,
    // Kept for the pages that pass it: in the bar the line under the title is always the muted grey.
    'quiet' => false,
    // The header as a band across the top of the console, with the actions inside it. Off for a page outside a console (a joiner's
    // account page, on the public site), which keeps the plain heading it has always had.
    'bar' => true,
    // Classes for the row inside the bar, so its title and actions line up with a page whose content is narrower than the column.
    'contain' => '',
    // The page's own glyph, as the path of a 24px stroke icon (the sidebar's, so the bar and the nav say the same thing). Bar only.
    'icon' => null,
])

{{--
    The top of every console page: where you are, what this is, what you can do here.

    It is a bar, not words on the page. The title and the actions floated on the white, with the button a screen's width from the
    title it belonged to, and nothing said they were one part of the page. The bar is the off-white of a card, runs from edge to
    edge of the column with a hairline under it, and keeps the title, the line about it and the actions in one place. Beside the
    sidebar its height starts where the sidebar's brand row ends, so the two hairlines meet; on a phone, with no sidebar to meet, it is
    only as tall as what is in it.

    Pages used to open with a bare title, so a host three levels down (roster → edit → a day) had no way
    back that was not the browser's, and the only way to know where they were was to remember how they
    got there. The trail is that answer. On a phone it folds to its last step, one 44px "back to Trips"
    link, because a four-word trail does not fit a 375px column and a back link is what a thumb wants.

    Actions go in the `actions` slot and sit level with the title. On a phone the line under the title is left out so the title and
    the actions are one line; they stay beside it however long the title is, which wraps instead; their buttons tighten their padding to leave it room.
--}}
@php($subtitle = trim((string) $slot) !== '' ? $slot : $sub)

@if($bar)
    <header {{ $attributes->class('page-bar flex items-stretch border-b border-ink/10 bg-gradient-to-b from-white to-canvas md:min-h-[68px]') }}>
        {{-- Relative so the terracotta tick can sit on the hairline under the title. --}}
        <div @class(['relative flex w-full flex-col justify-center py-2', $contain])>
            <span class="absolute -bottom-px left-0 h-[3px] w-14 rounded-t-full bg-gradient-to-r from-terra via-terra to-moss" aria-hidden="true"></span>
            @if(count($crumbs))
                @php($parent = end($crumbs))
                <nav aria-label="Breadcrumb" class="mb-0.5">
                    {{-- Phone: only the step above. --}}
                    <a href="{{ $parent[1] }}" wire:navigate dusk="back"
                       class="md:hidden -ml-2 inline-flex items-center gap-1 min-h-[44px] px-2 rounded-lg text-sm font-semibold text-ink/70 hover:text-ink">
                        <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 6l-6 6 6 6"/></svg>
                        {{ $parent[0] }}
                    </a>
                    {{-- Desktop: the whole trail. --}}
                    <ol class="hidden md:flex flex-wrap items-center gap-x-1 text-[13px] leading-5 text-ink/65">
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

            <div class="flex items-center justify-between gap-x-3 sm:flex-wrap sm:gap-x-6 sm:gap-y-3">
                <div class="flex min-w-0 items-center gap-3.5 max-sm:flex-1">
                    @if($icon)
                        <span class="hidden h-10 w-10 shrink-0 place-items-center rounded-xl bg-pine text-cream shadow-[0_8px_16px_-10px_rgba(44,56,38,.8)] ring-1 ring-pine/30 sm:grid" aria-hidden="true">
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}"/></svg>
                        </span>
                    @endif
                    <div class="min-w-0">
                        {{-- text-2xl brings its own 32px line; 28px keeps a title and one line under it inside the sidebar's 68px row. --}}
                        <h1 class="page-title font-brand text-xl max-[340px]:text-lg font-semibold leading-7 tracking-[-0.01em] text-pine sm:text-2xl sm:leading-7">{{ $title }}</h1>
                        @if($subtitle)
                            <p class="hidden max-w-2xl text-sm leading-5 text-ink-soft sm:block">{{ $subtitle }}</p>
                        @endif
                    </div>
                </div>

                @isset($actions)
                    <div class="flex items-center gap-2 max-sm:shrink-0 max-sm:[&_.con-btn]:px-3 max-[340px]:[&_.con-btn]:px-2 max-[340px]:[&_.con-btn]:gap-1 max-sm:[&_[dusk=share-toggle]]:px-3 max-[400px]:[&_.share-label]:sr-only max-[400px]:[&_[dusk=share-toggle]]:min-w-[44px] max-[400px]:[&_[dusk=share-toggle]]:justify-center sm:flex-wrap">{{ $actions }}</div>
                @endisset
            </div>
        </div>
    </header>
@else
    <header {{ $attributes->class('mb-7') }}>
        @if(count($crumbs))
            @php($parent = end($crumbs))
            <nav aria-label="Breadcrumb" class="mb-2">
                <a href="{{ $parent[1] }}" wire:navigate dusk="back"
                   class="md:hidden -ml-2 inline-flex items-center gap-1 min-h-[44px] px-2 rounded-lg text-sm font-semibold text-ink/70 hover:text-ink">
                    <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 6l-6 6 6 6"/></svg>
                    {{ $parent[0] }}
                </a>
                <ol class="hidden md:flex flex-wrap items-center gap-x-1 text-sm text-ink/65">
                    @foreach($crumbs as [$label, $href])
                        <li class="inline-flex items-center gap-1">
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
                @if($subtitle)
                    <p @class(['mt-1.5 max-w-2xl', 'text-sm text-ink-soft' => $quiet, 'text-ink/65' => ! $quiet])>{{ $subtitle }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    </header>
@endif
