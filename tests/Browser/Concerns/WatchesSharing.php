<?php

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;

/** Watches, in the browser, what leaves a page that makes a picture, and stands in for the share menu a phone opens for it. */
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

    /**
     * Stands in for the phone's share menu and notes each picture saved (a click on a download link) by its file name in
     * `window.saved`. `$menu` is what the menu does: 'none' (there is none, as on most computers), 'cancel' (the viewer
     * closes it) or 'fail' (it refuses, as one does once the tap that opened it has run out).
     */
    protected function stubShare(Browser $browser, string $menu): void
    {
        $browser->script(str_replace('__MENU__', $menu, <<<'JS'
window.saved ??= [];
window.shareAnswers = 0;
HTMLAnchorElement.prototype.click = function () { if (this.download) window.saved.push(this.download); };
const menu = '__MENU__';
Object.defineProperty(navigator, 'canShare', { value: menu === 'none' ? undefined : () => true, configurable: true });
Object.defineProperty(navigator, 'share', {
    value: () => {
        const answer = Promise.reject(new DOMException('stubbed', menu === 'cancel' ? 'AbortError' : 'NotAllowedError'));
        answer.catch(() => {}).then(() => { window.shareAnswers++; });

        return answer;
    },
    configurable: true,
});
JS));
    }

    /** Waits until the stubbed share menu has answered since `stubShare`. */
    protected function waitForShareAnswer(Browser $browser): void
    {
        $browser->waitUsing(5, 100, fn () => $browser->script('return window.shareAnswers')[0] >= 1);
    }

    /** Waits two animation frames. Alpine shows and hides an `x-show` block on the next frame after the tap, not in it. */
    protected function waitForPaint(Browser $browser): void
    {
        $browser->driver->executeAsyncScript('const done = arguments[arguments.length - 1]; requestAnimationFrame(() => requestAnimationFrame(() => done(true)));');
    }

    /** @param  list<string>  $names the files saved so far, in order */
    protected function assertSaved(Browser $browser, array $names): void
    {
        $this->assertSame($names, $browser->script('return window.saved')[0], 'the pictures saved so far');
    }

    /** Makes every photo the page reads wait until `finishPhoto` says so, the way a slow connection or a big file would. */
    protected function holdPhotos(Browser $browser): void
    {
        $browser->script(<<<'JS'
window.held = [];
const decode = HTMLImageElement.prototype.decode;
HTMLImageElement.prototype.decode = function () {
    return new Promise((resolve, reject) => {
        const held = { done: false, release: () => decode.call(this).then(resolve, reject).finally(() => { held.done = true; }) };
        window.held.push(held);
    });
};
JS);
    }

    /** Lets the nth photo the page was asked to read (counting from 0) finish, and waits until the page has dealt with it. */
    protected function finishPhoto(Browser $browser, int $nth): Browser
    {
        $browser->waitUsing(5, 100, fn () => $browser->script("return !! window.held[{$nth}]")[0]);
        $browser->script("window.held[{$nth}].release()");

        return $browser->waitUsing(5, 100, fn () => $browser->script("return window.held[{$nth}].done")[0]);
    }
}
