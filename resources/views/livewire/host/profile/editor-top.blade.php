{{--
    The top of the page, drawn as joiners see it, in your colour and pattern. The cover and the photo are buttons on the picture itself,
    and the name, town and tagline each open their field right under them when tapped, so nothing is a form until you ask for it.

    The colour and the pattern sit under the picture and change it as they are picked. The tags below the tagline are read-only here:
    they are picked in "How your trips feel".
--}}
@php
    // Accents::* fall back to the default for a key that is not in the palette, which the browser can send but save() refuses
    $theme = '--accent: '.\App\Support\Accents::hex($accent).'; --accent-soft: '.\App\Support\Accents::soft($accent).'; --accent-text: '.\App\Support\Accents::text($accent);
    // A tap on a part: opens its field under it, or shuts it again.
    $toggle = fn (string $part) => "editing = editing === '{$part}' ? null : '{$part}'";
    $element = 'group relative -mx-3 flex min-h-[44px] w-[calc(100%+1.5rem)] items-center rounded-2xl px-3 py-2.5 text-left transition-colors hover:bg-ink/[.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60';
    $pencil = '<span class="absolute right-2 top-2 grid h-8 w-8 place-items-center rounded-full bg-white text-ink/65 ring-1 ring-ink/10 transition group-hover:text-ink" aria-hidden="true"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9a2.1 2.1 0 0 0-3-3L5 17z"/></svg></span>';
    $ask = 'inline-flex items-center gap-2 pr-9 text-sm font-semibold text-ink/65';
    $plus = '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
    $camera = '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8.5h3l1.5-2h7l1.5 2h3V19H4z"/><circle cx="12" cy="13.4" r="3.2"/></svg>';
    $panel = 'mb-3 mt-2 rounded-2xl border border-ink/15 bg-surface p-4 sm:p-5';
@endphp

<div x-data="{ editing: null }">
    <div class="backdrop backdrop-{{ $backdrop }} rounded-3xl p-2 sm:p-5" style="{{ $theme }}" dusk="top-live">
        <article class="overflow-hidden rounded-2xl border border-ink/10 bg-white" aria-label="The top of your page">
            {{-- The poster, as joiners see it: your photo cut on a slant into your cover, your name on the cover side. Its buttons are
                 solid and the name lies on a shade, so both stay readable whatever the pictures are. --}}
            <div class="relative flex min-h-56 flex-col justify-end overflow-hidden text-cream sm:min-h-64" style="background: var(--accent)">
                <x-host-cover :url="$photos['cover']" />
                @unless($photos['cover'])<div class="absolute inset-0 bg-ink/35" aria-hidden="true"></div>@endunless
                <label class="absolute inset-y-0 left-0 z-10 w-[34%] max-w-[12rem] cursor-pointer sm:w-[40%]">
                    <input type="file" accept="image/*" wire:model="avatar" dusk="avatar-input" aria-label="{{ $photos['avatar'] ? 'Change your photo' : 'Add a photo' }}" class="peer sr-only">
                    <x-host-face :host="(object) ['avatar_url' => $photos['avatar'], 'initials' => $photos['initials']]" class="absolute inset-0 text-4xl" />
                    <span class="absolute bottom-3 left-3 grid h-9 w-9 place-items-center rounded-full bg-white text-ink/70 shadow-sm ring-1 ring-ink/15 peer-focus-visible:ring-2 peer-focus-visible:ring-moss" aria-hidden="true">{!! $camera !!}</span>
                </label>

                <div class="relative bg-gradient-to-t from-ink/85 via-ink/70 to-transparent pb-2 pl-[34%] pr-2 pt-16 sm:pl-[calc(min(40%,12rem)_+_0.25rem)]">
                    <button type="button" @click="{{ $toggle('name') }}" :aria-expanded="editing === 'name'" aria-controls="top-panel-name" dusk="live-name"
                            class="group relative block w-full rounded-2xl px-3 pb-4 pt-2.5 text-left transition-colors hover:bg-ink/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream">
                        <span class="block break-words text-xl font-bold leading-tight tracking-tight sm:text-2xl">{{ $name ?: 'Your name' }}</span>
                        <span class="block truncate pr-9 text-sm text-cream/90">&commat;{{ $handle ?: 'handle' }}</span>
                        {{-- low, beside the handle: a pencil at the top would take its width from every line of the name --}}
                        {!! str_replace('top-2', 'bottom-1', $pencil) !!}
                    </button>
                </div>

                <div class="absolute right-3 top-3 z-20 flex flex-wrap items-center justify-end gap-2 text-ink">
                    <span wire:loading wire:target="cover" class="rounded-full bg-white px-3.5 py-2 text-sm font-semibold shadow-sm">Uploading…</span>
                    @if($cover)
                        <button type="button" wire:click="$set('cover', null)" class="con-btn shadow-sm">Undo</button>
                    @endif
                    <label class="con-btn cursor-pointer shadow-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-moss/60">
                        <input type="file" accept="image/*" wire:model="cover" dusk="cover-input" class="sr-only">
                        {!! $camera !!}
                        {{ $photos['cover'] ? 'Change cover' : 'Add a cover photo' }}
                    </label>
                </div>
            </div>
            @error('cover')<p class="border-b border-ink/10 px-4 py-2.5 text-sm text-terra-deep sm:px-8" role="alert">{{ $message }}</p>@enderror

            <div class="px-4 pb-6 pt-2 sm:px-8">
                <p wire:loading wire:target="avatar" class="mt-2 text-sm text-ink-soft">Uploading your photo…</p>
                @error('avatar')<p class="mt-2 text-sm text-terra-deep" role="alert">{{ $message }}</p>@enderror
                @if($avatar)
                    <button type="button" wire:click="$set('avatar', null)" class="con-btn mt-2">Undo photo</button>
                @endif
                <div x-show="editing === 'name'" x-cloak id="top-panel-name" class="{{ $panel }}">
                    @include('livewire.host.profile.editor-name')
                </div>

                {{-- Town. --}}
                <button type="button" @click="{{ $toggle('base') }}" :aria-expanded="editing === 'base'" aria-controls="top-panel-base" dusk="live-base" class="{{ $element }}">
                    @if($baseLabel)
                        <span class="flex min-w-0 items-center gap-2 pr-9 text-sm font-semibold"><x-icon.pin class="h-4 w-4 text-moss" />{{ $baseLabel }}</span>
                    @else
                        <span class="{{ $ask }}">{!! $plus !!}Add where you are based</span>
                    @endif
                    {!! $pencil !!}
                </button>
                <div x-show="editing === 'base'" x-cloak id="top-panel-base" class="{{ $panel }}">
                    @include('livewire.host.profile.editor-base')
                </div>

                {{-- Tagline. --}}
                <button type="button" @click="{{ $toggle('tagline') }}" :aria-expanded="editing === 'tagline'" aria-controls="top-panel-tagline" dusk="live-tagline" class="{{ $element }}">
                    @if($tagline !== '')
                        <span class="block min-w-0 pr-9 font-medium" style="color: var(--accent-text)">{{ $tagline }}</span>
                    @else
                        <span class="{{ $ask }}">{!! $plus !!}Add a one-line promise</span>
                    @endif
                    {!! $pencil !!}
                </button>
                <div x-show="editing === 'tagline'" x-cloak id="top-panel-tagline" class="{{ $panel }}">
                    @include('livewire.host.profile.editor-tagline')
                </div>

                @if($vibes)
                    <ul class="mt-1 flex flex-wrap gap-1.5" aria-label="How your trips feel">
                        @foreach($vibes as $vibe)
                            <li class="rounded-full px-3 py-1 text-xs font-semibold" style="background: var(--accent-soft); color: var(--accent-text)">{{ $vibeCatalog[$vibe] ?? $vibe }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </article>
    </div>
    <p class="mt-3 text-[13px] text-ink-soft">Your tags are picked in How your trips feel, and your bio is written in About you.</p>

    <div class="mt-6 border-t border-ink/10 pt-6">
        @include('livewire.host.profile.editor-look')
    </div>
</div>
