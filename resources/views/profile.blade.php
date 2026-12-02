<x-layouts.site>
    <div class="max-w-2xl mx-auto px-6 py-12">
        <h1 class="tracking-tight font-semibold text-4xl">Account settings</h1>
        <p class="text-ink/65 mt-2">Manage your profile, password, and account.</p>

        <div class="mt-8 space-y-5">
            <section class="rounded-2xl border border-ink/8 bg-surface p-6 sm:p-8">
                <div class="max-w-xl">
                    <livewire:profile.update-profile-information-form />
                </div>
            </section>

            {{-- Joiners only: a host does not book, so there is nothing for these to fill in. --}}
            @if(auth()->user()->role === 'joiner')
                <section class="rounded-2xl border border-ink/8 bg-surface p-6 sm:p-8">
                    <div class="max-w-xl">
                        <livewire:profile.update-booking-details-form />
                    </div>
                </section>
            @endif

            <section class="rounded-2xl border border-ink/8 bg-surface p-6 sm:p-8">
                <div class="max-w-xl">
                    <livewire:profile.update-password-form />
                </div>
            </section>

            <form method="POST" action="{{ route('logout') }}" class="md:hidden">
                @csrf
                <button class="w-full rounded-2xl border border-ink/10 bg-surface min-h-[52px] font-semibold text-ink hover:bg-ink/[.03] active:scale-[.99] transition" dusk="account-logout">Log out</button>
            </form>

            <section class="rounded-2xl border border-terra/20 bg-terra/[.03] p-6 sm:p-8">
                <div class="max-w-xl">
                    <livewire:profile.delete-user-form />
                </div>
            </section>
        </div>
    </div>
</x-layouts.site>
