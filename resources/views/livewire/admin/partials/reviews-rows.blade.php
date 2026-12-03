{{-- What joiners wrote: the rating to spot at a glance, the words, and what they were about. --}}
@foreach($rows as $rev)
    @php
        $target = $rev->reviewable;
        [$targetName, $targetHref] = match (true) {
            $target instanceof \App\Models\Trip => [$target->title, $target->status === 'published' ? route('trips.show', $target) : null],
            $target instanceof \App\Models\User => [$target->name, $target->handle ? route('hosts.show', $target) : null],
            $target instanceof \App\Models\Place => [$target->name, null],
            default => [null, null],
        };
        $low = $rev->rating <= 2;
    @endphp
    <x-admin.row wire:key="admin-review-{{ $rev->id }}" dusk="admin-review-{{ $rev->id }}">
        <x-slot:lead>
            {{-- The low ones are the ones staff look for, so they are the ones that stand out. --}}
            <span class="flex h-12 w-12 flex-col items-center justify-center rounded-xl {{ $low ? 'bg-terra/10 text-terra-deep' : 'bg-amber/15 text-amber-deep' }}">
                <span class="text-base font-semibold leading-none tabular-nums">{{ $rev->rating }}</span>
                <svg viewBox="0 0 24 24" class="mt-0.5 h-3 w-3" fill="currentColor" aria-hidden="true"><path d="m12 3.6 2.6 5.3 5.8.8-4.2 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.2-4.1 5.8-.8z"/></svg>
                <span class="sr-only">out of 5</span>
            </span>
        </x-slot:lead>

        <div class="flex flex-wrap items-start gap-x-2.5 gap-y-1">
            <p class="min-w-0 flex-1 basis-64 {{ $rev->body ? 'text-ink/85' : 'text-ink/65' }}">{{ $rev->body ? \Illuminate\Support\Str::limit($rev->body, 180) : 'Rating only, no words' }}</p>
            @if($rev->hidden_at)
                <x-badge tone="amber" dot>Hidden</x-badge>
            @endif
        </div>
        <p class="mt-1 text-sm text-ink/65">
            {{ $rev->joiner?->name ?? 'Unknown' }}
            @if($targetName)
                on @if($targetHref)<a href="{{ $targetHref }}" class="underline-offset-4 hover:text-ink hover:underline">{{ $targetName }}</a>@else{{ $targetName }}@endif
            @endif
            · {{ $rev->created_at?->timezone('Asia/Manila')->format('j M Y') }}
        </p>

        <x-slot:actions>
            @if($rev->hidden_at)
                <button type="button" wire:click="unhideReview({{ $rev->id }})" dusk="unhide-{{ $rev->id }}" class="con-btn">Restore</button>
            @else
                <x-confirm-action
                    action="hideReview({{ $rev->id }})"
                    title="Hide this review?"
                    body="It stops showing publicly and stops counting toward the rating. The words are kept, and you can restore it."
                    confirm-label="Yes, hide it"
                    cancel-label="Leave it"
                    tone="terra" icon="warning"
                    dusk="hide-{{ $rev->id }}"
                    class="con-btn con-btn-danger">Hide</x-confirm-action>
            @endif
        </x-slot:actions>
    </x-admin.row>
@endforeach
