<?php

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;

/** Watches, in the browser, what leaves a page that makes a picture. */
trait WatchesSharing
{
    /** Notes every request the page makes from here on, to prove that a photo picked never leaves the device. */
    protected function watchRequests(Browser $browser): void
    {
        $browser->script(<<<'JS'
window.sent = [];
window.known = new Set(performance.getEntriesByType('resource').map((entry) => entry.name));
const fetched = window.fetch;
window.fetch = (...args) => (window.sent.push(`fetch ${args[0]?.url ?? args[0]}`), fetched(...args));
const open = XMLHttpRequest.prototype.open;
XMLHttpRequest.prototype.open = function (method, url, ...rest) { window.sent.push(`xhr ${method} ${url}`); return open.call(this, method, url, ...rest); };
navigator.sendBeacon = (url) => (window.sent.push(`beacon ${url}`), true);
JS);
    }

    /** What the page asked for since `watchRequests`: its own calls, and anything else it loaded (a picture, a script) that is not on the device. */
    protected function assertNothingSent(Browser $browser): void
    {
        $sent = $browser->script(<<<'JS'
const loaded = performance.getEntriesByType('resource').filter((entry) => ! window.known.has(entry.name) && ! entry.name.startsWith('blob:'));
return [...window.sent, ...loaded.map((entry) => `load ${entry.name}`)];
JS)[0];

        $this->assertSame([], $sent, 'the page sent a request');
    }
}
