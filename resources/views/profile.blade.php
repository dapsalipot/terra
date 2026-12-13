{{--
    Account settings: how a person signs in, and who the account says they are. The page round it, shell, header and rail, is x-rail-page. In a
    console each part is a card with its own title and a muted line, as every page there is; on the public site they are divided by hairlines
    instead of boxed.
--}}
@php($me = auth()->user())
@php($cards = $me->isAdmin() || $me->isHost())
@php($block = $cards ? 'card' : 'flat-section')

{{-- Joiners only get booking details: a host does not book, so there is nothing for these to fill in. --}}
@php($sections = ['profile' => 'Profile'] + ($me->role === 'joiner' ? ['booking' => 'Booking details', 'emergency' => 'Emergency contacts'] : []) + ['password' => 'Password', 'delete' => 'Delete account'])

<x-rail-page title="joinr.ph · Account settings" heading="Account settings" active="account" :sections="$sections"
             nav-label="Sections of account settings" nav-dusk="account-sections">
    <x-slot:intro>Signed in as <span class="font-semibold text-ink">{{ $me->email }}</span> · {{ $me->isAdmin() ? 'Admin' : ($me->isHost() ? 'Host' : 'Joiner') }} account.</x-slot:intro>

    {{-- A console's parts fill the column and sit two across on a very wide screen; the site's stay one readable column. --}}
    <div @class(['min-w-0', 'max-w-2xl' => ! $cards, 'grid grid-cols-1 gap-4 2xl:grid-cols-2 2xl:items-start' => $cards])>
                <x-dynamic-component :component="$block" :lift="$cards" id="profile" data-spy title="Profile" class="rail-part"
                               :sub="$me->isHost() ? 'Your name, the email you sign in with, and the address of your page.' : 'Your name and the email you sign in with.'">
                        <livewire:profile.update-profile-information-form />
                    </x-dynamic-component>

                    @if($me->role === 'joiner')
                        <x-dynamic-component :component="$block" :lift="$cards" id="booking" data-spy title="Booking details" class="rail-part"
                                   sub="Optional. Your mobile number, birthday and gender fill in a booking for you, so you only type them once. A host sees them only for a trip you book.">
                            <livewire:profile.update-booking-details-form />
                        </x-dynamic-component>

                        <x-dynamic-component :component="$block" :lift="$cards" id="emergency" data-spy title="Emergency contacts" class="rail-part"
                                   sub="Save people once, then pick one on a booking instead of typing them. A host sees only the one you pick for that trip.">
                            <livewire:profile.emergency-contacts />
                        </x-dynamic-component>
                    @endif

                    <x-dynamic-component :component="$block" :lift="$cards" id="password" data-spy title="Password" class="rail-part">
                        <livewire:profile.update-password-form />
                    </x-dynamic-component>

                    {{-- A phone's top bar has no Log out, so the account page is where it is. From md up the sidebar or top bar has one. --}}
                    <x-dynamic-component :component="$block" title="Sign out" class="md:hidden">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="con-btn w-full" dusk="account-logout">Log out of this device</button>
                        </form>
                    </x-dynamic-component>

                    @if($cards)
                        <x-card lift id="delete" data-spy title="Delete account" sub="Permanently removes your account and what is attached to it. This cannot be undone."
                                      class="rail-part border-terra/30 [&_h2]:text-terra-deep">
                            <livewire:profile.delete-user-form />
                        </x-card>
                    @else
                        <section id="delete" data-spy class="rail-part mt-10 border-t border-terra/30 pt-6">
                            <h2 class="tracking-tight font-semibold text-xl text-terra-deep">Delete account</h2>
                            <p class="mt-0.5 mb-4 text-sm text-ink/65">Permanently removes your account and what is attached to it. This cannot be undone.</p>
                            <livewire:profile.delete-user-form />
                        </section>
                    @endif
    </div>
</x-rail-page>
