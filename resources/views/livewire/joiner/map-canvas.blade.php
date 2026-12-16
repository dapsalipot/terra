{{--
    The browser's side of the map. A click, Enter or Space asks the page for a province by sending
    province-picked from its path. Whatever the page then has selected ($wire.$parent) is marked here, and the
    province in hand, picked or focused from the keyboard, gets a ring drawn over its neighbours.
--}}
<div x-data="{
        // A ring is the province drawn again on top, its outline and its fill (app.css puts the strokes behind the
        // fill). With no province there is nothing to draw.
        ring(name, key) {
            const province = key ? this.$root.querySelector(`[data-province='${key}']`) : null;
            const level = province?.getAttribute('class').match(/level-(\d)/)?.[1];
            const fill = level ? `var(--map-${level})` : (province?.classList.contains('is-veiled') ? 'url(#map-veiled)' : 'url(#map-locked)');
            this.$root.querySelectorAll(`[data-ring='${name}'] path`).forEach((path) => {
                path.setAttribute('d', province?.getAttribute('d') ?? '');
                path.style.fill = fill;
            });
        },
        mark(key) {
            this.$root.querySelectorAll('[data-province]').forEach((path) => path.dataset.province === key
                ? path.setAttribute('aria-current', 'true')
                : path.removeAttribute('aria-current'));
            this.ring('selected', key);
        },
        pick(event) {
            const hit = event.target.closest('[data-province], [data-inset-of]');
            if (! hit) return;
            event.preventDefault(); // Space would scroll the page
            const key = hit.dataset.province ?? hit.dataset.insetOf;
            // From the province itself, even for a tap on its inset, so that the focus can come back to it.
            this.$root.querySelector(`[data-province='${key}']`)
                .dispatchEvent(new CustomEvent('province-picked', { bubbles: true, detail: key }));
        },
     }"
     x-effect="mark($wire.$parent.selected)"
     x-on:click="pick($event)"
     x-on:keydown.enter="pick($event)"
     x-on:keydown.space="pick($event)"
     x-on:focusin="ring('focus', $event.target.matches(':focus-visible') ? $event.target.dataset.province : null)"
     x-on:focusout="ring('focus', null)">
    {{-- On a wide screen the height is held to the window, and the drawing centres itself in the width. --}}
    <x-province-map :counts="$counts" :veiled="$veiled" :selected="$selected" class="mx-auto block h-auto max-h-[max(80vh,30rem)] w-full" />
</div>
