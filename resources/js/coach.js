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
    let wasWide = false;

    const shown = (el) => {
        const box = el.getBoundingClientRect();

        return box.width > 0 && box.height > 0;
    };
    const find = (key) => [...document.querySelectorAll(`[data-coach~="${key}"]`)].find(shown);

    const edge = 12;
    const gap = 14;
    // Until it is placed the card is kept out of sight: x-show puts it on screen a frame after `open`, and it has no place yet.
    const unplaced = { top: 'auto', right: 'auto', bottom: 'auto', left: 'auto', visibility: 'hidden' };
    const clamp = (n, low, high) => Math.max(low, Math.min(n, high));

    /** Where a card of this size goes beside the ring on a wide screen: the first side it fits whole, a corner if none. */
    const beside = (ring, w, h) => {
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const midX = ring.left + ring.width / 2;
        const midY = ring.top + ring.height / 2;
        const across = clamp(midX - w / 2, edge, vw - w - edge);
        const down = clamp(midY - h / 2, edge, vh - h - edge);

        const sides = {
            right: ring.left + ring.width + gap + w <= vw - edge && { left: ring.left + ring.width + gap, top: down },
            below: ring.top + ring.height + gap + h <= vh - edge && { top: ring.top + ring.height + gap, left: across },
            above: ring.top - gap - h >= edge && { top: ring.top - gap - h, left: across },
            left: ring.left - gap - w >= edge && { left: ring.left - gap - w, top: down },
        };
        // A part of the bar along the top is looked down on, so the card goes under it; one in the sidebar, beside it.
        const order = ring.top < 100 ? ['below', 'right', 'above', 'left'] : ['right', 'below', 'above', 'left'];
        const side = order.find((name) => sides[name]);

        return side ? sides[side] : { left: edge, top: edge };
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
        /** CSS for the card's edges. Every edge is always named, so a move leaves none of the last one behind. */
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

            wasWide = wide.matches;
            this.at = 0;
            this.open = true;
            document.body.classList.add('overflow-hidden');
            this.show();
            // x-show puts the card on screen a frame later and x-trap starts later still, so it waits for the card to be there.
            this.$afterShow(() => {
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

            if (! this.open) {
                return;
            }

            // Not on screen yet, so it has no size to place by: try again on the frame that shows it.
            if (! card.offsetHeight) {
                return requestAnimationFrame(() => this.dock());
            }

            if (wide.matches) {
                const at = beside(this.ring, card.offsetWidth, card.offsetHeight);

                this.card = { top: `${at.top}px`, left: `${at.left}px`, right: 'auto', bottom: 'auto', visibility: 'visible' };

                return;
            }

            // On a phone the card spans the screen, on the edge farther from the part: the tab bar at the bottom is nearly always the part,
            // so the card is at the top; for one up there, it sits above the tab bar.
            const low = this.ring.top + this.ring.height / 2 > window.innerHeight / 2;

            this.card = {
                top: low ? `calc(${edge}px + env(safe-area-inset-top))` : 'auto',
                bottom: low ? 'auto' : 'calc(var(--tabbar-top) + 0.75rem)',
                left: `${edge}px`,
                right: `${edge}px`,
                visibility: 'visible',
            };
        },

        /** The screen changed shape. Across the line between a phone and a desktop the navigation is a different one, so the tour ends. */
        resized() {
            if (! this.open) {
                return;
            }

            if (wide.matches !== wasWide || ! targets[this.at]?.isConnected) {
                return this.close();
            }

            this.show();
        },
    };
};
