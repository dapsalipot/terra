<?php

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;

/**
 * Checks for pages whose words lie on a photo, which the contrast audit skips, and for browsers that cannot size
 * containers.
 */
trait ChecksPhotoPages
{
    /** What Safari before 16 sees: it drops the rules that need container units. Such a browser cannot size a container
     *  either, so its stage takes its height from the card. */
    protected const NO_CONTAINER_UNITS = <<<'JS'
    let dropped = 0;
    const drop = (owner) => {
        for (let i = owner.cssRules.length - 1; i >= 0; i--) {
            const rule = owner.cssRules[i];
            if (rule instanceof CSSSupportsRule && rule.conditionText.includes('cqw')) { owner.deleteRule(i); dropped++; }
            else if (rule.cssRules?.length) drop(rule);
        }
    };
    for (const sheet of document.styleSheets) drop(sheet);
    document.head.insertAdjacentHTML('beforeend', '<style>.tour-show-stage { container-type: normal; }</style>');
    return dropped;
    JS;

    private const WORST_CASE = <<<'JS'
    const rgba = (c) => { const p = c.match(/[\d.]+/g).map(Number); return { r: p[0], g: p[1], b: p[2], a: p[3] ?? 1 }; };
    const over = (top, under) => ({ r: top.r * top.a + under.r * (1 - top.a), g: top.g * top.a + under.g * (1 - top.a), b: top.b * top.a + under.b * (1 - top.a), a: 1 });
    const lum = ({ r, g, b }) => [r, g, b].map((v) => v / 255).map((v) => (v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);

    // Colours at rest: a tab read part-way through its 150ms fade is neither of its two states.
    document.head.insertAdjacentHTML('beforeend', '<style>* { transition: none !important; }</style>');

    const holder = document.querySelector(arguments[0]);
    const worst = over(rgba(getComputedStyle(holder.querySelector('[data-photo-veil]')).backgroundColor), { r: 255, g: 255, b: 255 });
    let checked = 0;
    const failures = [];

    for (const el of holder.querySelectorAll('*')) {
        if (![...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) continue;
        // a step that is not shown keeps its place, hidden
        if (el.closest('[aria-hidden=true], .wordmark') || !el.getClientRects().length || getComputedStyle(el).visibility === 'hidden') continue;

        const layers = [];
        for (let n = el; n !== holder; n = n.parentElement) layers.unshift(rgba(getComputedStyle(n).backgroundColor));
        const behind = layers.reduce((under, layer) => over(layer, under), worst);
        const style = getComputedStyle(el);
        const [light, dark] = [lum(over(rgba(style.color), behind)), lum(behind)].sort((a, b) => b - a);
        const ratio = (light + .05) / (dark + .05);
        const size = parseFloat(style.fontSize);

        checked++;
        if (ratio < (size >= 24 || (size >= 18.66 && parseInt(style.fontWeight) >= 700) ? 3 : 4.5)) failures.push(`${el.textContent.trim().slice(0, 40)} ${ratio.toFixed(2)}:1`);
    }

    return { checked, failures };
    JS;

    /**
     * Every line on a photo, against the lightest the photo could be behind its flat veil. $holder is the element that
     * holds the photo and its [data-photo-veil]; its own background lies under the photo, so it is not counted.
     *
     * @return array{checked: int, failures: list<string>}
     */
    protected function worstCaseOverPhoto(Browser $browser, string $holder): array
    {
        return $browser->driver->executeScript(self::WORST_CASE, [$holder]);
    }
}
