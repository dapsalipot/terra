{{-- Register Now, on the phone's first screen and at the foot of each tray: down to the form, through signupIntro. --}}
<a href="#signup-form" x-on:click.prevent="toForm()"
   {{ $attributes->class('flex min-h-[52px] items-center justify-center gap-2 rounded-full bg-terra px-6 font-semibold text-cream hover:bg-terra-deep focus:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2') }}>
    Register Now
    <svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12l7 7 7-7"/></svg>
</a>
