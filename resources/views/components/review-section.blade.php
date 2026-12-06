@props(['title', 'step', 'label' => null])

{{--
    A section of the review screen. The Edit button returns to the step that owns this
    content, so a host who spots a wrong price on the last screen does not have to walk
    backwards through every step to reach it.
--}}
<section class="py-5 first:pt-0 border-t border-ink/10 first:border-t-0">
    <header class="flex items-center gap-3 mb-3">
        <h2 class="flex-1 min-w-0 font-semibold text-lg truncate">{{ $title }}</h2>
        <button type="button" wire:click="goToStep({{ $step }})" dusk="edit-step-{{ $step }}"
                aria-label="Edit {{ $label ?? $title }}"
                class="shrink-0 -my-2 -mr-3 inline-flex items-center gap-1.5 rounded-lg px-3 min-h-[44px] text-sm font-semibold text-pine hover:bg-moss/10 transition-colors">
            <svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>
            Edit
        </button>
    </header>
    <div>{{ $slot }}</div>
</section>
