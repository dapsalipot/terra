/**
 * The site tour: a short walk round the navigation, one stop at a time, for someone new to the site (see App\Support\Coach for the
 * stops and resources/views/components/coach.blade.php for the markup).
 *
 * It is not a page of its own. A ring is drawn round the part being pointed at, and its very large shadow is the dim over the rest; a
 * card says what that part is for. A stop is found by its `data-coach` key, and one with nothing of that name on screen, like the
 * sidebar's Payments on a phone, is left out, so the tour is as long as what can be shown and "2 of 4" is true. Nothing is stored:
 * whether to offer the tour is the Welcome card's business, and a tour is one page with nothing to resume.
 */
export default (stops) => {
    const wide = window.matchMedia('(min-width: 768px)');
    // Kept out of the component's data: Alpine has nothing to watch in them, and it would wrap each element in a proxy.
    let targets = [];

    const shown = (el) => {
        const box = el.getBoundingClientRect();

        return box.width > 0 && box.height > 0;
    };
    const find = (key) => [...document.querySelectorAll(`[data-coach~="${key}"]`)].find(shown);

    const edge = 12;
    const gap = 14;
    // Until it is placed the card is kept out of sight: x-show puts it on screen a frame after `open`, and it has no place yet.
    const unplaced = { visibility: 'hidden' };
    const clamp = (n, low, high) => Math.max(low, Math.min(n, high));

    /** Where a card of this size goes on a wide screen: under a part of the top bar, beside a part of the sidebar, and always on the screen. */
    const beside = (ring, w, h) => {
        // Under only while it fits there, so that a very short window does not put the card over the part.
        const under = ring.top < 100 && ring.top + ring.height + gap + h <= window.innerHeight - edge;
        const left = under ? ring.left + (ring.width - w) / 2 : ring.left + ring.width + gap;
        const top = under ? ring.top + ring.height + gap : ring.top + (ring.height - h) / 2;

        return {
            left: `${clamp(left, edge, window.innerWidth - w - edge)}px`,
            top: `${clamp(top, edge, window.innerHeight - h - edge)}px`,
        };
    };

    return {
        stops,
        /** The stops with a part of the navigation on this screen, in order. */
        list: [],
        at: 0,
        open: false,
        /** What x-trap follows: `open`, once the card is on screen. */
        held: false,
        /** The part being pointed at, with its margin, in screen pixels. */
        ring: { top: 0, left: 0, width: 0, height: 0 },
        /** CSS for the card's edges. Alpine takes the last move's off before it puts the new ones on, so only the edges used are named. */
        card: { ...unplaced },

        get step() {
            return this.list[this.at] ?? { title: '', text: '' };
        },

        get last() {
            return this.at === this.list.length - 1;
        },

        /** Starts the tour at its first stop. Does nothing when no stop is on this page, rather than open an empty card. */
        start() {
            targets = [];
            this.list = this.stops.filter((stop) => {
                const el = find(stop.key);

                if (el) {
                    targets.push(el);
                }

                return Boolean(el);
            });

            if (! this.list.length) {
                return;
            }

            this.at = 0;
            this.open = true;
            document.body.classList.add('overflow-hidden');
            this.show();
            // x-show puts the card on screen a frame later and x-trap starts later still. Until then the card has no size to be placed
            // by, so it is docked, and the keyboard held in it, once it is there.
            this.$afterShow(() => {
                this.dock();
                this.held = this.open;
            });
        },

        next() {
            if (this.last) {
                return this.close();
            }

            this.go(this.at + 1);
        },

        back() {
            this.go(Math.max(this.at - 1, 0));

            // Back is not there at the first stop, so the keyboard is moved off it before it goes.
            if (this.at === 0) {
                this.$refs.next.focus();
            }
        },

        go(index) {
            this.at = index;
            this.show();
        },

        /** Ends the tour. The focus goes back to what had it, which x-trap does when it lets go. */
        close() {
            this.open = false;
            this.held = false;
            this.card = { ...unplaced };
            document.body.classList.remove('overflow-hidden');
        },

        /** Draws the ring round the current stop and puts the card beside it. */
        show() {
            const el = targets[this.at];

            if (! this.open || ! el) {
                return;
            }

            // The sidebar scrolls when the window is short, and the part may be out of sight in it.
            el.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            const box = el.getBoundingClientRect();
            const pad = 6;

            this.ring = { top: box.top - pad, left: box.left - pad, width: box.width + pad * 2, height: box.height + pad * 2 };
            // The new words are on the card once Alpine has written them, and only then is its height the one to place by.
            this.$nextTick(() => this.dock());
        },

        dock() {
            const card = this.$refs.card;

            if (! this.open || ! card.offsetHeight) {
                return;
            }

            if (wide.matches) {
                this.card = beside(this.ring, card.offsetWidth, card.offsetHeight);

                return;
            }

            // On a phone the card spans the screen, on the edge farther from the part: the tab bar at the bottom is nearly always the part,
            // so the card is at the top; for one up there, it sits above the tab bar.
            const low = this.ring.top + this.ring.height / 2 > window.innerHeight / 2;

            const across = { left: `${edge}px`, right: `${edge}px` };

            this.card = low
                ? { ...across, top: `calc(${edge}px + env(safe-area-inset-top))` }
                : { ...across, bottom: 'calc(var(--tabbar-top) + 0.75rem)' };
        },

        /** The screen changed shape. Across the line between a phone and a desktop the navigation is a different one, and its parts are
         *  gone from the screen, so the tour ends. */
        resized() {
            if (! this.open) {
                return;
            }

            if (! shown(targets[this.at])) {
                return this.close();
            }

            this.show();
        },
    };
};
