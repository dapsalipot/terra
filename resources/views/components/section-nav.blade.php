@props([
    // The parts of the page, in order: [id => label]. Each id is an element on the page that carries `data-spy`.
    'sections',
    // What the strip is called to a screen reader.
    'label',
    // Parts that are not done yet and hold something back: [id => 'required']. They carry a dot and the word, so it is not colour alone.
    'flagged' => [],
    // From lg up, stand as a column beside the page instead of a strip above it.
    'rail' => false,
    // Where it sticks. The console's phone top bar scrolls away, so the strip sticks to the top of the screen; a page under a header that
    // stays (the public site's) passes a `top` that clears it, and a rail on a desktop stands clear of the top too.
    'top' => 'top-0',
    // What the strip is painted over the page in, so it is the page's own colour: canvas, or the admin's white.
    'bg' => 'bg-white/90',
    'dusk' => null,
])

{{--
    The way round a long page: a strip of jump links that follows the scroll and fills in the part on screen.

    One check decides which part that is, on every scroll: the last part whose top has passed a quarter of the way down the screen,
    or the last part of all once the page is at its end, because a short last part never gets that far up. A tap on a link names its
    part for a moment first, so a page that cannot scroll that part to the top does not fill in a different one under the finger.
    On a phone the later links sit past the strip's edge, so the current one is kept in view as the page moves.
--}}
<nav aria-label="{{ $label }}" @if($dusk) dusk="{{ $dusk }}" @endif
     x-data="{
         current: '{{ array_key_first($sections) }}',
         held: 0,
         spy() {
             if (Date.now() < this.held) return;
             const parts = [...document.querySelectorAll('[data-spy]')];
             if (! parts.length) return;
             const end = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
             this.current = (end ? parts[parts.length - 1] : (parts.filter((el) => el.getBoundingClientRect().top <= window.innerHeight * .25).pop() ?? parts[0])).id;
         },
     }"
     x-init="spy();
             $watch('current', () => $nextTick(() => {
                 const strip = $refs.strip, chip = strip.querySelector('[aria-current]');
                 if (chip) strip.scrollBy({ left: chip.getBoundingClientRect().left - strip.getBoundingClientRect().left - (strip.clientWidth - chip.offsetWidth) / 2, behavior: 'smooth' });
             }));"
     x-on:scroll.window.passive="spy()" x-on:resize.window.passive="spy()"
     class="sticky {{ $top }} z-20 -mx-5 sm:-mx-6 md:-mx-10 lg:mx-0 mb-6 px-5 sm:px-6 md:px-10 lg:px-0 border-b border-ink/10 {{ $bg }} backdrop-blur-sm
            {{ $rail ? 'lg:mb-0 lg:border-b-0 lg:bg-transparent lg:backdrop-blur-none' : '' }}">
    <ul x-ref="strip" class="flex gap-1 overflow-x-auto py-1.5 [scrollbar-width:none] {{ $rail ? 'lg:flex-col lg:overflow-visible lg:py-0' : '' }}">
        @foreach($sections as $id => $text)
            <li class="shrink-0 {{ $rail ? 'lg:shrink' : '' }}">
                <a href="#{{ $id }}" x-on:click="current = '{{ $id }}'; held = Date.now() + 900" dusk="jump-{{ $id }}"
                   :aria-current="current === '{{ $id }}' ? 'location' : null"
                   :class="current === '{{ $id }}' ? 'bg-pine text-cream' : 'text-ink/70 hover:bg-ink/5 hover:text-ink'"
                   class="inline-flex items-center gap-2 min-h-[44px] rounded-full px-4 text-sm font-semibold whitespace-nowrap transition-colors {{ $rail ? 'lg:flex lg:w-full lg:rounded-xl' : '' }}">
                    {{ $text }}
                    @if(isset($flagged[$id]))
                        <span class="w-2 h-2 rounded-full bg-terra" aria-hidden="true"></span>
                        <span class="sr-only">— {{ $flagged[$id] }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
</nav>
