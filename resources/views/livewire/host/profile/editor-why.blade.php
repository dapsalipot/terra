{{--
    Up to three reasons to join, as a checklist. Tapped from ideas instead of typed into three empty boxes; a host who has their own
    words writes one line and adds it. The lines are only ever changed by the server as a whole list (Profile::toggleHighlight).
--}}
<div class="space-y-6">
    <div>
        <div class="mb-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <span class="text-sm font-semibold text-ink/70">Your reasons <span class="font-normal text-ink-soft">· {{ count($lines) }} of 3</span></span>
            <x-profile.shown-on :on="['page', 'trip']" />
        </div>

        @if($lines)
            <ol class="space-y-2" dusk="why-lines">
                @foreach($lines as $i => $line)
                    <li wire:key="why-{{ $i }}-{{ md5($line) }}" class="flex min-h-[48px] items-center gap-3 rounded-xl border border-moss/40 bg-moss/[.07] py-1 pl-4 pr-1">
                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-pine" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                        <span class="min-w-0 flex-1 text-sm font-semibold">{{ $line }}</span>
                        <button type="button" wire:click="removeHighlight({{ $i }})" dusk="why-remove-{{ $i }}" aria-label="Remove: {{ $line }}"
                                class="grid h-11 w-11 shrink-0 place-items-center rounded-lg text-ink/65 transition-colors hover:bg-ink/5 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </li>
                @endforeach
            </ol>
        @else
            <p class="rounded-xl border-2 border-dashed border-ink/15 px-4 py-4 text-sm text-ink-soft">Nothing yet. Tap a few of the ideas below.</p>
        @endif
        @error('highlights')<p class="mt-2 text-sm text-terra-deep">{{ $message }}</p>@enderror
        @error('highlights.*')<p class="mt-2 text-sm text-terra-deep">{{ $message }}</p>@enderror
    </div>

    @php($full = count($lines) >= 3)
    <div>
        <p class="mb-2.5 text-sm font-semibold text-ink/70">Ideas <span class="font-normal text-ink-soft">· tap the ones that are true for you</span></p>
        <div class="flex flex-wrap gap-2" role="group" aria-label="Ideas for why to join you">
            @foreach($ideas as $idea)
                @continue(in_array(\Illuminate\Support\Str::lower($idea), array_map(\Illuminate\Support\Str::lower(...), $lines), true))
                <button type="button" wire:click="toggleHighlight(@js($idea))" wire:key="idea-{{ md5($idea) }}" @disabled($full)
                        class="inline-flex min-h-[44px] items-center gap-2 rounded-full border border-ink/15 px-4 py-2 text-left text-sm font-semibold transition hover:border-ink/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-40">
                    <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    {{ $idea }}
                </button>
            @endforeach
        </div>
        @if($full)
            <p class="mt-2.5 text-[13px] text-ink-soft">Three is the most. Remove one to add another.</p>
        @endif
    </div>

    <div x-data="{ writing: false }">
        <button type="button" x-show="! writing" @click="writing = true; $nextTick(() => $refs.own.focus())" @disabled($full) dusk="why-write" class="con-btn disabled:cursor-not-allowed disabled:opacity-40">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.1 2.1 0 0 0-3-3L5 17z"/></svg>
            Write your own
        </button>
        <div x-show="writing" x-cloak>
            <label for="why-own" class="mb-2 block text-sm font-semibold text-ink/70">Your own line</label>
            <div class="flex flex-wrap gap-2">
                <input id="why-own" x-ref="own" wire:model="ownHighlight" @keydown.enter.prevent="$wire.addOwnHighlight()" type="text" maxlength="80" dusk="why-own"
                       placeholder="A good meal waiting at the end" class="field min-w-0 flex-1 basis-56">
                <button type="button" wire:click="addOwnHighlight" dusk="why-add" class="con-btn con-btn-primary">Add</button>
            </div>
            @error('ownHighlight')<p class="mt-1.5 text-sm text-terra-deep">{{ $message }}</p>@enderror
        </div>
    </div>
</div>
