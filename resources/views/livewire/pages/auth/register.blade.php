<?php

use App\Models\User;
use App\Services\SocialAuthService;
use App\Support\JoinerDetails;
use App\Support\SocialProviders;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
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
    // A joiner may add these now or leave them for their first booking. See App\Support\JoinerDetails.
    public string $phone = '';
    public string $birthday = '';
    public string $gender = '';

    /** A shared link can ask for either role (the landing page links organisers here); anything else means joining. */
    public function mount(): void
    {
        if (! in_array($this->role, ['joiner', 'host'], true)) {
            $this->role = 'joiner';
        }

        // A guest who left a booking form to sign up brings what they typed there (set by the booking form, once).
        if ($carried = session()->pull('signup_prefill')) {
            $this->role = 'joiner';
            $this->name = (string) ($carried['name'] ?? '');
            $this->email = (string) ($carried['email'] ?? '');
            $this->phone = (string) ($carried['phone'] ?? '');
            $this->birthday = (string) ($carried['birthday'] ?? '');
            $this->gender = (string) ($carried['gender'] ?? '');
        }
    }

    /**
     * Handle an incoming registration request. Role is chosen at signup and
     * never switched — a host additionally gets a handle and a host profile.
     */
    public function register(): void
    {
        try {
            $validated = $this->validate([
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
                'role' => ['required', 'in:joiner,host'],
                'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
                // Only a joiner is asked for them, so a host who typed some and then switched sides is not held to them.
                ...($this->role === 'host' ? [] : JoinerDetails::rules()),
            ], JoinerDetails::messages(), JoinerDetails::attributes());
        } catch (ValidationException $e) {
            // The extra details sit in a closed section: open it when a message is waiting inside.
            $this->dispatch('signup-errors', fields: array_keys($e->errors()));

            throw $e;
        }

        $validated['password'] = Hash::make($validated['password']);

        if ($validated['role'] === 'host') {
            $validated['handle'] = User::uniqueHandle($validated['name']);
        } else {
            $validated = [...$validated, ...JoinerDetails::clean($validated)];
        }

        event(new Registered($user = User::create($validated)));

        if ($user->isHost()) {
            $user->hostProfile()->create(['currency' => 'PHP']);
        }

        Auth::login($user);

        // Someone sent here from a page, such as a guest who tapped Go Premium, goes back to it.
        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }

    /** Google, from this page: the side picked here goes along, so a new account gets it. */
    public function continueWith(string $provider, SocialAuthService $social): void
    {
        abort_unless(array_key_exists($provider, SocialProviders::enabled()), 404);

        $social->chooseSide($this->role);

        $this->redirect(route('social.continue', $provider));
    }
}; ?>

{{-- Both columns are drawn here: the photo column follows the Joiner or Host choice, and the guest layout is drawn only
     once, so it could not. Below 1024px the first screen shows the features, and the form is the second screen. On wide
     screens the photo column is the wider one: the tour's drawings get the room, and the form keeps its own width. --}}
<div class="min-h-screen lg:grid lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
    {{-- The role comes from the browser and is only checked when the form is sent, so the tour, like the headings below,
         treats anything but host as joining. --}}
    @php($side = $role === 'host' ? 'host' : 'joiner')
    @php($line = $side === 'host' ? 'List trips to 3 places free. joinr.ph takes no cut.' : 'Free to sign up. Keep every trip in one place.')
    <x-signup-tour.intro :role="$side" :line="$line" />

    <x-auth.photo-panel veil="bg-ink/75" padding="px-[clamp(20px,2.2vw,36px)] py-[clamp(18px,2.8vh,32px)]">
        <x-signup-tour.panel :role="$side" />
    </x-auth.photo-panel>

    <x-auth.form-column compact id="signup-form">
        {{-- Why the person is here when they were sent: Google was pressed on the log-in page for an address with no account. --}}
        @if(session('status'))
            <p role="status" class="mb-3 rounded-xl bg-moss/10 px-3.5 py-2.5 text-sm text-ink">{{ session('status') }}</p>
        @endif
        <h1 tabindex="-1" class="text-center text-[22px] font-semibold leading-7 tracking-tight focus:outline-none lg:text-left lg:text-3xl">{{ $role === 'host' ? 'Create your host account' : 'Create your joiner account' }}</h1>
        {{-- Below 1024px this line is on the first screen. --}}
        <p class="text-center text-xs text-ink/65 max-lg:hidden lg:mt-1 lg:text-left lg:text-sm">{{ $line }}</p>

        <form wire:submit="register" class="mt-3.5 lg:mt-5">
            {{-- Asked first: it is chosen once and decides the rest of the form. No field takes focus on load, so a
                 phone does not open its keyboard over this choice. --}}
            <fieldset>
                <legend class="w-full text-center text-xs font-medium text-ink/70 lg:text-left lg:text-sm">I'm signing up as a <span class="font-normal">(you can't switch later)</span></legend>
                <x-signup-tour.role-switch name="role" />
                <x-input-error :messages="$errors->get('role')" class="mt-2" />
            </fieldset>

            {{-- Both sides: the button takes the side picked above along to Google. --}}
            <x-social-auth label="or use your email" :divider-after="true" action="continueWith" />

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

            {{-- Closed, so the form stays short: a joiner can say these now, or leave them for their first booking, which asks
                 anyway. wire:ignore.self stops the form's own updates from shutting it again while it is filled in. --}}
            @if($role !== 'host')
                <details wire:ignore.self dusk="signup-more" @if($phone || $birthday || $gender) open @endif
                         x-on:signup-errors.window="if ($event.detail.fields?.some(f => ['phone', 'birthday', 'gender'].includes(f))) $el.open = true" class="group mt-3.5 rounded-2xl border border-ink/10 bg-surface lg:mt-4">
                    <summary class="flex min-h-[48px] cursor-pointer list-none items-center justify-between gap-3 rounded-2xl px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-moss [&::-webkit-details-marker]:hidden">
                        <span>Mobile, birthday and gender <span class="font-normal text-ink/65">· optional</span></span>
                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                    </summary>
                    <div class="px-4 pb-4">
                        <p class="text-xs text-ink/65">A booking fills these in for you, so you only type them once. A host sees them only for a trip you book. Emergency contacts are saved on your account page.</p>
                        <x-booking-details-fields class="mt-4" />
                    </div>
                </details>
            @endif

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
