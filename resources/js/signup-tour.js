/**
 * The sign-up page's tour in the photo column. Its steps are tabs: a click or an arrow key shows one. On wide screens it
 * also moves on by itself every six seconds until someone picks a step or presses Pause; Play starts it again. It waits
 * while the pointer or the keyboard is on it, and never moves for someone whose device asks for less motion.
 */
export const signupTour = (count) => {
    // Kept out of the component's data: Alpine has nothing to watch in them.
    const wide = window.matchMedia('(min-width: 1024px)');
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    let timer;
    let recheck;

    return {
        step: 0,
        count,
        /** Set by picking a step or pressing Pause. Only Play clears it: the tour never starts again by itself. */
        stopped: false,
        hovered: false,
        focused: false,
        /** The device asks for less motion, so the tour never moves and there is nothing to pause. */
        still: calm.matches,

        init() {
            recheck = () => {
                this.still = calm.matches;
                this.schedule();
            };
            wide.addEventListener('change', recheck);
            calm.addEventListener('change', recheck);
            this.schedule();
        },

        /** Alpine calls this when it drops the tour, as when the other side's replaces it, so it stops ticking. */
        destroy() {
            clearTimeout(timer);
            wide.removeEventListener('change', recheck);
            calm.removeEventListener('change', recheck);
        },

        /** Shows the step someone chose, going round from either end. From then on the tour stays where they put it. */
        pick(index) {
            this.stopped = true;
            this.step = (index + this.count) % this.count;
            this.schedule();
        },

        /** The same from the keyboard, which takes the focus along to the step's tab. */
        go(index) {
            this.pick(index);
            // The tabs are always on the page, so there is nothing to wait for before moving the focus.
            this.$root.querySelectorAll('[role=tab]')[this.step].focus();
        },

        /** The Pause button, which turns into Play. */
        toggle() {
            this.stopped = ! this.stopped;

            // Play means start now, even though the pointer and the focus are on the button.
            if (! this.stopped) {
                this.hovered = false;
                this.focused = false;
            }

            this.schedule();
        },

        /** The pointer ('hovered') or the focus ('focused') arriving or leaving. */
        hold(what, on) {
            this[what] = on;
            this.schedule();
        },

        /** At most one six-second wait: cleared, then started afresh only while the tour may move. */
        schedule() {
            clearTimeout(timer);

            if (this.stopped || this.hovered || this.focused || ! wide.matches || calm.matches) {
                return;
            }

            timer = setTimeout(() => {
                this.step = (this.step + 1) % this.count;
                this.schedule();
            }, 6000);
        },
    };
};

/** The phone tour's dots: they follow whichever card is mostly in view as it is swiped. */
export const signupStrip = () => {
    let observer;

    return {
        at: 0,

        init() {
            // The scroller's ref is set when Alpine reaches it, a tick after this.
            this.$nextTick(() => {
                observer = new IntersectionObserver((entries) => entries.forEach((entry) => {
                    // The first report calls any card in view "intersecting", however little of it, so check the share.
                    if (entry.intersectionRatio >= 0.6) {
                        this.at = Number(entry.target.dataset.index);
                    }
                }), { root: this.$refs.scroller, threshold: 0.6 });

                this.$refs.scroller.querySelectorAll('[data-index]').forEach((card) => observer.observe(card));
            });
        },

        destroy() {
            observer?.disconnect();
        },
    };
};
