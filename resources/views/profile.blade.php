{{--
    Account settings: how a person signs in, and who the account says they are.

    It opens in the shell of whoever is signed in (a host's console, an admin's, the public site for a joiner), so it is one more
    page of the place they already work in, with that place's navigation around it, not a second website. A rail of jump links
    beside the parts (a strip above on a phone) says which part is on screen. In the admin's console each part is a card with
    its own title and a muted line, as every page there is; in the others the parts are divided by hairlines instead of boxed.
--}}
@php($me = auth()->user())
@php($console = $me->isAdmin() || $me->isHost())
@php($cards = $console)
@php($shell = $me->isAdmin() ? 'layouts.admin' : ($me->isHost() ? 'layouts.host' : 'layouts.site'))
@php($block = $cards ? 'card' : 'flat-section')

{{-- Joiners only get booking details: a host does not book, so there is nothing for these to fill in. --}}
@php($sections = ['profile' => 'Profile'] + ($me->role === 'joiner' ? ['booking' => 'Booking details', 'emergency' => 'Emergency contacts'] : []) + ['password' => 'Password', 'delete' => 'Delete account'])

{{-- The console's phone top bar scrolls away, so its strip sticks to the top of the screen; the site's header stays, and its strip sticks
     under that. And how far a jump leaves the part from the top of the screen. --}}
@php($top = $console ? 'top-0 lg:top-8' : 'top-[68px] lg:top-24')
@php($jump = $console ? 'scroll-mt-24 lg:scroll-mt-8' : 'scroll-mt-[9rem] lg:scroll-mt-28')
@php($crumbs = $me->isAdmin() ? [['Overview', route('admin.dashboard')]] : ($me->isHost() ? [['Dashboard', route('host.dashboard')]] : []))

<x-dynamic-component :component="$shell" title="joinr.ph · Account settings" active="account">
    {{-- A console's header is a bar across the column, so it sits outside the width the parts are held to; the public site's stays in its page. --}}
    <div @class(['mx-auto max-w-5xl px-5 py-8 sm:px-6 md:py-12' => ! $console])>
        <x-page-header title="Account settings" :crumbs="$crumbs" :quiet="$cards" :bar="$console">
            Signed in as <span class="font-semibold text-ink">{{ $me->email }}</span> · {{ $me->isAdmin() ? 'Admin' : ($me->isHost() ? 'Host' : 'Joiner') }} account.
        </x-page-header>

        <div>
            <div class="items-start lg:grid lg:grid-cols-[11rem_minmax(0,1fr)] lg:gap-12">
                <x-section-nav :sections="$sections" label="Sections of account settings" dusk="account-sections" :top="$top" :bg="$cards ? 'bg-white/90' : 'bg-canvas/90'" rail />

                {{-- A console's parts fill the column and sit two across on a very wide screen; the site's stay one readable column. --}}
                <div @class(['min-w-0', 'max-w-2xl' => ! $cards, 'grid grid-cols-1 gap-4 2xl:grid-cols-2 2xl:items-start' => $cards])>
                    <x-dynamic-component :component="$block" :lift="$cards" id="profile" data-spy title="Profile" :class="$jump"
                               :sub="$me->isHost() ? 'Your name, the email you sign in with, and the address of your page.' : 'Your name and the email you sign in with.'">
                        <livewire:profile.update-profile-information-form />
                    </x-dynamic-component>

                    @if($me->role === 'joiner')
                        <x-dynamic-component :component="$block" :lift="$cards" id="booking" data-spy title="Booking details" :class="$jump"
                                   sub="Optional. Your mobile number, birthday and gender fill in a booking for you, so you only type them once. A host sees them only for a trip you book.">
                            <livewire:profile.update-booking-details-form />
                        </x-dynamic-component>

                        <x-dynamic-component :component="$block" :lift="$cards" id="emergency" data-spy title="Emergency contacts" :class="$jump"
                                   sub="Save people once, then pick one on a booking instead of typing them. A host sees only the one you pick for that trip.">
                            <livewire:profile.emergency-contacts />
                        </x-dynamic-component>
                    @endif

                    <x-dynamic-component :component="$block" :lift="$cards" id="password" data-spy title="Password" :class="$jump">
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
                                      class="{{ $jump }} border-terra/30 [&_h2]:text-terra-deep">
                            <livewire:profile.delete-user-form />
                        </x-card>
                    @else
                        <section id="delete" data-spy class="{{ $jump }} mt-10 border-t border-terra/30 pt-6">
                            <h2 class="tracking-tight font-semibold text-xl text-terra-deep">Delete account</h2>
                            <p class="mt-0.5 mb-4 text-sm text-ink/65">Permanently removes your account and what is attached to it. This cannot be undone.</p>
                            <livewire:profile.delete-user-form />
                        </section>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-dynamic-component>
