{{--
    Account settings: how a person signs in, and who the account says they are.

    It opens in the shell of whoever is signed in (a host's console, an admin's, the public site for a joiner), so it is one more
    page of the place they already work in, with that place's navigation around it, not a second website. The parts are divided by
    hairlines instead of boxed, and a rail of jump links beside them (a strip above on a phone) says which part is on screen.
--}}
@php($me = auth()->user())
@php($console = $me->isAdmin() || $me->isHost())
@php($shell = $me->isAdmin() ? 'layouts.admin' : ($me->isHost() ? 'layouts.host' : 'layouts.site'))

{{-- Joiners only get booking details: a host does not book, so there is nothing for these to fill in. --}}
@php($sections = ['profile' => 'Profile'] + ($me->role === 'joiner' ? ['booking' => 'Booking details'] : []) + ['password' => 'Password', 'delete' => 'Delete account'])

{{-- Under the console's phone top bar, or the site's taller one; and how far a jump leaves the part from the top of the screen. --}}
@php($top = $console ? 'top-[56px] md:top-0 lg:top-8' : 'top-[68px] lg:top-24')
@php($jump = $console ? 'scroll-mt-[8.5rem] md:scroll-mt-24 lg:scroll-mt-8' : 'scroll-mt-[9rem] lg:scroll-mt-28')
@php($crumbs = $me->isAdmin() ? [['Overview', route('admin.dashboard')]] : ($me->isHost() ? [['Dashboard', route('host.dashboard')]] : []))

<x-dynamic-component :component="$shell" title="joinr.ph · Account settings" active="account">
    <div @class(['max-w-4xl' => $console, 'mx-auto max-w-5xl px-5 py-8 sm:px-6 md:py-12' => ! $console])>
        <x-page-header title="Account settings" :crumbs="$crumbs">
            Signed in as <span class="font-semibold text-ink">{{ $me->email }}</span> · {{ $me->isAdmin() ? 'Admin' : ($me->isHost() ? 'Host' : 'Joiner') }} account.
        </x-page-header>

        <div class="items-start lg:grid lg:grid-cols-[11rem_minmax(0,1fr)] lg:gap-12">
            <x-section-nav :sections="$sections" label="Sections of account settings" dusk="account-sections" :top="$top" rail />

            <div class="min-w-0 max-w-2xl">
                <x-section id="profile" data-spy title="Profile" :class="$jump"
                           :sub="$me->isHost() ? 'Your name, the email you sign in with, and the address of your page.' : 'Your name and the email you sign in with.'">
                    <livewire:profile.update-profile-information-form />
                </x-section>

                @if($me->role === 'joiner')
                    <x-section id="booking" data-spy title="Booking details" :class="$jump"
                               sub="Optional. A booking fills these in for you, so you only type them once. A host sees them only for a trip you book.">
                        <livewire:profile.update-booking-details-form />
                    </x-section>
                @endif

                <x-section id="password" data-spy title="Password" :class="$jump">
                    <livewire:profile.update-password-form />
                </x-section>

                {{-- A phone's top bar has no Log out, so the account page is where it is. From md up the sidebar or top bar has one. --}}
                <x-section title="Sign out" class="md:hidden">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="con-btn w-full" dusk="account-logout">Log out of this device</button>
                    </form>
                </x-section>

                <section id="delete" data-spy class="{{ $jump }} mt-10 border-t border-terra/30 pt-6">
                    <h2 class="tracking-tight font-semibold text-xl text-terra-deep">Delete account</h2>
                    <p class="mt-0.5 mb-4 text-sm text-ink/65">Permanently removes your account and what is attached to it. This cannot be undone.</p>
                    <livewire:profile.delete-user-form />
                </section>
            </div>
        </div>
    </div>
</x-dynamic-component>
