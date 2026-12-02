{{--
    One entry in a console list: something to recognise it by (`lead`), what it is (the body), and what can be done to it
    (`actions`). `below` is for anything that needs the row's whole width, such as a form.

    The status sits beside the title inside the body, not in a column of its own: in a table as wide as the screen, the
    name was at one end of the row and its status and button a thousand pixels away.

    Where the actions go depends on the room the body has. On a phone they drop under it and share its width, so each is
    a full-size thing to tap. Beside the sidebar on a tablet they stay under the body, at their own size, lined up with
    its text. Only on a wide screen do they sit at the row's far end, because that is where the body still has room.
--}}
<li {{ $attributes->class('grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-4 gap-y-3 px-4 py-4 sm:px-5 lg:grid-cols-[auto_minmax(0,1fr)_auto] lg:items-center') }}>
    <div class="shrink-0">{{ $lead }}</div>
    <div class="min-w-0">{{ $slot }}</div>

    @isset($actions)
        <div class="col-span-2 grid grid-cols-[repeat(auto-fit,minmax(5.5rem,1fr))] gap-2 sm:col-span-1 sm:col-start-2 sm:flex sm:flex-wrap lg:col-start-3 lg:justify-end">{{ $actions }}</div>
    @endisset

    @isset($below)
        <div class="col-span-2 flex flex-col gap-3 lg:col-span-3">{{ $below }}</div>
    @endisset
</li>
