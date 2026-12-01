<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.guest', ['ownColumns' => true])] class extends Component
{
    public string $name = '';
    public string $email = '';
    #[Url]
    public string $role = 'joiner';
    public string $password = '';
    public string $password_confirmation = '';

    /** A shared link can ask for either role (the landing page links organisers here); anything else means joining. */
    public function mount(): void
    {
        if (! in_array($this->role, ['joiner', 'host'], true)) {
            $this->role = 'joiner';
        }
    }

    /**
     * Handle an incoming registration request. Role is chosen at signup and
     * never switched — a host additionally gets a handle and a host profile.
     */
    public function register(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'role' => ['required', 'in:joiner,host'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $validated['password'] = Hash::make($validated['password']);

        if ($validated['role'] === 'host') {
            $validated['handle'] = $this->uniqueHandle($validated['name']);
        }

        event(new Registered($user = User::create($validated)));

        if ($user->isHost()) {
            $user->hostProfile()->create(['currency' => 'PHP']);
        }

        Auth::login($user);

        // Someone sent here from a page, such as a guest who tapped Go Premium, goes back to it.
        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }

    private function uniqueHandle(string $name): string
    {
        $base = Str::slug($name) ?: 'host';
        $handle = $base;
        $i = 1;

        while (User::where('handle', $handle)->exists()) {
            $handle = $base.'-'.(++$i);
        }

        return $handle;
    }
}; ?>

{{-- Both columns are drawn here: the photo column follows the Joiner or Host choice, and the guest layout is drawn only
     once, so it could not. --}}
<div class="min-h-screen lg:grid lg:grid-cols-2">
    {{-- The role comes from the browser and is only checked when the form is sent, so the tour, like the headings below,
         treats anything but host as joining. --}}
    @php($side = $role === 'host' ? 'host' : 'joiner')
    <x-auth.photo-panel veil="bg-ink/75" padding="p-8 [@media(min-height:760px)]:p-12">
        <p class="mt-5 text-3xl font-semibold leading-tight tracking-tight text-cream xl:text-4xl">Join ka na</p>
        <x-signup-tour.panel :role="$side" />
    </x-auth.photo-panel>

    <x-auth.form-column compact>
        <h1 class="text-center text-[19px] font-semibold leading-6 tracking-tight lg:text-left lg:text-3xl">{{ $role === 'host' ? 'Create your host account' : 'Create your joiner account' }}</h1>
        <p class="text-center text-xs text-ink/65 lg:mt-1 lg:text-left lg:text-sm">{{ $role === 'host' ? 'List trips to 3 places free. joinr.ph takes no cut.' : 'Free to sign up. Keep every trip in one place.' }}</p>

        <form wire:submit="register" class="mt-2 lg:mt-5">
            {{-- Asked first: it is chosen once and decides the rest of the form. No field takes focus on load, so a
                 phone does not open its keyboard over this choice. --}}
            <fieldset>
                <legend class="w-full text-center text-xs font-medium text-ink/70 lg:text-left lg:text-sm">I'm signing up as a <span class="font-normal">(you can't switch later)</span></legend>
                {{-- On a phone, one slim Joiner or Host switch. Each radio sits just before the half it draws, which follows it with
                     peer styles: unlike :has(), those reach every browser, so the chosen side always shows. The shared name makes
                     the two one group, so the arrow keys move between them. --}}
                <div class="mt-1.5 grid grid-cols-2 max-lg:gap-1 max-lg:rounded-full max-lg:border max-lg:border-ink/15 max-lg:bg-surface max-lg:p-[3px] lg:mt-2 lg:gap-3">
                    @foreach(['joiner' => ['Joiner', 'Find and reserve trips', 'mountain'], 'host' => ['Host', 'Post to 3 places free, get paid directly', 'calendar']] as $value => [$title, $about, $icon])
                        <label class="relative flex cursor-pointer flex-col lg:rounded-2xl lg:border lg:border-ink/15 lg:bg-surface lg:px-3.5 lg:py-3 lg:transition-colors lg:hover:border-ink/35 lg:has-[:checked]:border-pine lg:has-[:checked]:ring-1 lg:has-[:checked]:ring-pine">
                            <input type="radio" name="role" wire:model.live="role" value="{{ $value }}" class="peer border-ink/35 text-pine focus:ring-moss max-lg:sr-only lg:absolute lg:right-3.5 lg:top-3.5 lg:h-4 lg:w-4">
                            <span class="flex flex-col max-lg:min-h-[44px] max-lg:justify-center max-lg:rounded-full max-lg:px-3 max-lg:transition-colors max-lg:peer-checked:bg-pine max-lg:peer-checked:text-cream max-lg:peer-focus-visible:ring-2 max-lg:peer-focus-visible:ring-moss max-lg:peer-focus-visible:ring-offset-2 max-lg:peer-checked:[&_svg]:text-cream">
                                <span class="flex items-center gap-2 max-lg:justify-center">
                                    <x-dynamic-component :component="'icon.'.$icon" class="h-5 w-5 shrink-0 text-terra" />
                                    <span class="text-sm font-semibold">{{ $title }}</span>
                                </span>
                                <span class="mt-1 text-xs leading-snug text-ink/65 max-lg:hidden">{{ $about }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('role')" class="mt-2" />
            </fieldset>

            <x-signup-tour.rows :role="$side" />

            {{-- A Google sign-up is always a joiner (SocialAuthService never makes a host from one), so offering it
                 beside the Host choice would hand a host an account they can never switch. --}}
            @if($role === 'joiner')
                <x-social-auth label="or use your email" :divider-after="true" />
            @endif

            <div class="mt-3 space-y-3.5 lg:mt-4">
                <div>
                    <x-input-label for="name" :value="__('Name')" />
                    <x-text-input wire:model="name" id="name" class="block mt-1 w-full" type="text" name="name" required autocomplete="name" />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="email" :value="__('Email')" />
                    <x-text-input wire:model="email" id="email" class="block mt-1 w-full" type="email" name="email" required autocomplete="username" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                {{-- One switch shows both password fields, so a typo can be seen rather than guessed at. --}}
                <div x-data="{ show: false }" class="space-y-3.5">
                    <div>
                        <x-input-label for="password" :value="__('Password')" />
                        <div class="relative mt-1">
                            <x-text-input wire:model="password" id="password" class="block w-full pr-20" type="password" x-bind:type="show ? 'text' : 'password'"
                                          name="password" required autocomplete="new-password" aria-describedby="password-hint" />
                            <button type="button" x-on:click="show = ! show" dusk="show-password"
                                    class="absolute inset-y-0 right-1 flex min-w-[44px] items-center justify-center rounded-lg px-3 text-sm font-semibold text-ink/65 hover:text-ink">
                                <span x-text="show ? 'Hide' : 'Show'">Show</span><span class="sr-only">&nbsp;password</span>
                            </button>
                        </div>
                        <p id="password-hint" class="mt-1 text-xs text-ink/65">At least 8 characters.</p>
                        <x-input-error :messages="$errors->get('password')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
                        <x-text-input wire:model="password_confirmation" id="password_confirmation" class="block mt-1 w-full" type="password" x-bind:type="show ? 'text' : 'password'"
                                      name="password_confirmation" required autocomplete="new-password" />
                        <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
                    </div>
                </div>
            </div>

            <button type="submit" wire:loading.attr="disabled" wire:target="register" dusk="register-submit"
                    class="mt-5 inline-flex min-h-[52px] w-full items-center justify-center rounded-full bg-terra px-6 font-semibold text-cream transition hover:bg-terra-deep focus:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2 active:scale-[.99] disabled:opacity-70">
                <span wire:loading.remove wire:target="register">{{ $role === 'host' ? 'Create host account' : 'Create joiner account' }}</span>
                <span wire:loading wire:target="register">Creating your account…</span>
            </button>

            <p class="mt-4 text-center text-sm text-ink/65">
                Already have an account?
                <a href="{{ route('login') }}" wire:navigate class="rounded font-semibold text-ink underline underline-offset-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-moss">Log in</a>
            </p>
        </form>
    </x-auth.form-column>
</div>
