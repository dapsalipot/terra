{{-- Your Philippines: the home page's example map, beside the story picture of it that people share. The map's licence
     asks for credit, which sits outside the hidden drawing so its link can be reached. --}}
<x-signup-tour.frame name="joiner-map">
    <div class="flex items-stretch justify-center gap-[0.65em]">
        <div class="grid min-w-0 flex-1 place-items-center rounded-[0.8em] bg-pine p-[0.5em]">
            <img src="{{ asset('images/ph-map-teaser.svg') }}" alt="" width="523" height="900" loading="lazy" class="h-[10.8em] w-auto">
        </div>
        <div class="flex w-[6.6em] shrink-0 flex-col items-center justify-between rounded-[0.8em] border-[0.15em] border-terra/70 bg-pine px-[0.4em] py-[0.55em]">
            <img src="{{ asset('images/ph-map-teaser.svg') }}" alt="" width="523" height="900" loading="lazy" class="h-[8.3em] w-auto">
            <span class="font-brand font-semibold text-cream">joinr<span class="text-terra">.ph</span></span>
        </div>
    </div>
    <x-slot:caption>
        Map: NAMRIA, PSA and OCHA via geoBoundaries, simplified.
        <a href="https://creativecommons.org/licenses/by/3.0/igo/" class="rounded underline underline-offset-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-current">CC BY 3.0 IGO</a>
    </x-slot:caption>
</x-signup-tour.frame>
