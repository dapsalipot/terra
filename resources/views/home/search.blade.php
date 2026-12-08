{{-- The search the page opens on, on the plain header and over the full-screen photo alike. --}}
<form action="{{ route('trips.index') }}" method="get" role="search"
      class="mx-auto flex max-w-2xl items-stretch rounded-full border border-ink/10 bg-surface text-left shadow-[0_6px_24px_-10px_rgba(31,28,21,.28)] transition-shadow focus-within:shadow-[0_10px_32px_-10px_rgba(31,28,21,.4)]">
    <label class="flex min-w-0 flex-1 cursor-text flex-col justify-center rounded-full px-6 py-2.5 max-md:px-5 max-md:py-2 transition-colors hover:bg-ink/[.04]">
        <span class="text-xs font-semibold"><span class="md:hidden">Explore</span><span class="max-md:hidden">Where</span></span>
        <input type="search" name="search" placeholder="Search destinations or trips" autocomplete="off"
               class="w-full min-w-0 border-0 bg-transparent p-0 text-sm text-ink placeholder:text-ink/65 focus:ring-0" dusk="home-search">
    </label>

    @if(count($types))
        <span class="my-3 hidden w-px bg-ink/10 md:block" aria-hidden="true"></span>
        <label class="hidden min-w-0 flex-1 flex-col justify-center rounded-full px-6 py-2.5 transition-colors hover:bg-ink/[.04] md:flex">
            <span class="text-xs font-semibold">Terrain</span>
            <select name="category" class="w-full border-0 bg-transparent p-0 pr-6 text-sm text-ink/65 focus:ring-0">
                <option value="">Any terrain</option>
                @foreach($types as $type)
                    <option value="{{ $type['key'] }}">{{ $type['label'] }}</option>
                @endforeach
            </select>
        </label>
    @endif

    <button type="submit" aria-label="Search trips"
            class="m-2 grid h-12 w-12 max-md:m-1.5 max-md:h-11 max-md:w-11 shrink-0 place-items-center rounded-full bg-terra text-cream transition hover:bg-terra-deep active:scale-95">
        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.6"/><path d="M15.8 15.8l4.7 4.7"/></svg>
    </button>
</form>
