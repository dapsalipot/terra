<?php

use App\Models\User;
use App\Support\Handles;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component
{
    public string $name = '';
    public string $email = '';
    public string $handle = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
        $this->handle = (string) Auth::user()->handle;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'handle' => Handles::rules($user->id),
        ], Handles::messages());

        // an empty handle means "no public page", not an empty string in a unique column
        $validated['handle'] = $validated['handle'] !== '' ? $validated['handle'] : null;

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-updated', name: $user->name);
        $this->dispatch('notify', 'Profile saved.');
    }
}; ?>

{{-- Only the form: the page puts the heading above it. A form is the root so there is one element for Livewire to own. --}}
<form wire:submit="updateProfileInformation" class="space-y-5">
    <label class="block">
        <span class="field-label">Name</span>
        <input wire:model="name" type="text" autocomplete="name" required class="field">
        @error('name')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
    </label>

    {{-- The handle is a host's public address, so show it as the URL it becomes. Nobody else has a page at one. --}}
    @if(auth()->user()->isHost())
        <div>
            <label for="handle" class="field-label">Page address</label>
            <div class="flex items-stretch overflow-hidden rounded-xl border border-ink/15 bg-surface focus-within:border-moss focus-within:ring-1 focus-within:ring-moss">
                <span class="grid place-items-center whitespace-nowrap border-r border-ink/15 bg-ink/[.04] px-3.5 text-base text-ink/65">
                    {{ rtrim(parse_url(config('app.url'), PHP_URL_HOST) ?: config('app.url'), '/') }}/
                </span>
                <input wire:model.blur="handle" id="handle" type="text" dusk="handle" placeholder="trailco" autocomplete="off" spellcheck="false" autocapitalize="none"
                       class="min-w-0 flex-1 border-0 bg-transparent px-3 py-3 text-base placeholder:text-ink/65 focus:ring-0">
            </div>
            <p class="mt-1.5 text-sm text-ink/65">
                @if($handle)
                    Your page is at
                    <a href="{{ url('/'.$handle) }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-pine underline underline-offset-4">{{ url('/'.$handle) }}</a>.
                @else
                    Pick a handle to get a public page. Leave it blank to stay unlisted.
                @endif
                What is on it is edited on <a href="{{ route('host.profile') }}" wire:navigate class="font-semibold text-pine underline underline-offset-4">Your page</a>.
            </p>
            @error('handle')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
        </div>
    @endif

    <label class="block">
        <span class="field-label">Email</span>
        <input wire:model="email" type="email" autocomplete="username" required class="field">
        @error('email')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
    </label>

    <button class="con-btn con-btn-primary" wire:loading.attr="disabled" wire:target="updateProfileInformation">Save changes</button>
</form>
