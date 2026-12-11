<?php

/*
 * The collapsible cards of the trip form open on what is already chosen. The server only says how a card starts: once the host is on the
 * page, their own open and close is theirs, and a Livewire update must not put it back (removing the only pickup point closed the card
 * under the host, because the server's "open" had turned false and Alpine took the new value).
 */

it('keeps a card open or shut as the host left it when Livewire redraws the page', function () {
    $this->blade('<x-form-card title="Pickup points" :open="true">inside</x-form-card>')
        ->assertSee('wire:ignore.self', false)
        ->assertSee('open: true', false)
        ->assertSee('inside');
});
