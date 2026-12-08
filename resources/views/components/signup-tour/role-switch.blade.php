@props(['name', 'about' => true, 'onPhoto' => false])

{{-- The Joiner or Host choice. Below 1024px sign-up has it twice, on the first screen and on the form, each pair under
     its own name; both set the one role, so they always agree. On a phone it is one slim switch, see-through on the
     first screen's photo with the chosen side cream. Each radio sits just before the half it draws, which follows it
     with peer styles: unlike :has(), those reach every browser, so the chosen side always shows. The shared name makes
     a pair one group, so the arrow keys move between them. --}}
<div @class(['mt-1.5 grid grid-cols-2 max-lg:gap-1 max-lg:rounded-full max-lg:border max-lg:p-[3px] lg:mt-2 lg:gap-3',
    'max-lg:border-ink/15 max-lg:bg-surface' => ! $onPhoto, 'max-lg:border-cream/30 max-lg:bg-ink/30' => $onPhoto])>
    @foreach(['joiner' => ['Joiner', 'Find and reserve trips', 'mountain'], 'host' => ['Host', 'Post to '.\App\Support\HostPlaceLimit::free().' places free, get paid directly', 'calendar']] as $value => [$title, $description, $icon])
        <label class="relative flex cursor-pointer flex-col lg:rounded-2xl lg:border lg:border-ink/15 lg:bg-surface lg:px-3.5 lg:py-3 lg:transition-colors lg:hover:border-ink/35 lg:has-[:checked]:border-pine lg:has-[:checked]:ring-1 lg:has-[:checked]:ring-pine">
            <input type="radio" name="{{ $name }}" wire:model.live="role" value="{{ $value }}" class="peer border-ink/35 text-pine focus:ring-moss max-lg:sr-only lg:absolute lg:right-3.5 lg:top-3.5 lg:h-4 lg:w-4">
            <span @class(['flex flex-col max-lg:min-h-[44px] max-lg:justify-center max-lg:rounded-full max-lg:px-3 max-lg:transition-colors max-lg:peer-focus-visible:ring-2',
                'max-lg:peer-checked:bg-pine max-lg:peer-checked:text-cream max-lg:peer-focus-visible:ring-moss max-lg:peer-focus-visible:ring-offset-2 max-lg:peer-checked:[&_svg]:text-cream' => ! $onPhoto,
                'max-lg:text-cream max-lg:peer-checked:bg-cream max-lg:peer-checked:text-ink max-lg:peer-focus-visible:ring-cream max-lg:peer-focus-visible:ring-offset-0' => $onPhoto])>
                <span class="flex items-center gap-2 max-lg:justify-center">
                    <x-dynamic-component :component="'icon.'.$icon" :class="'h-5 w-5 shrink-0 '.($onPhoto ? '' : 'text-terra')" />
                    <span class="text-sm font-semibold">{{ $title }}</span>
                </span>
                @if($about)
                    <span class="mt-1 text-xs leading-snug text-ink/65 max-lg:hidden">{{ $description }}</span>
                @endif
            </span>
        </label>
    @endforeach
</div>
