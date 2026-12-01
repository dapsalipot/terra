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

/**
 * The first screen of sign-up below 1024px: one step at a time, picked with its tab or a swipe, and a tray with all that a
 * step does. Nothing moves by itself.
 */
export const signupIntro = (count) => {
    // Kept out of the component's data: Alpine has nothing to watch in them.
    const wide = window.matchMedia('(min-width: 1024px)');
    let opener;
    let widened;
    let touch;

    return {
        step: 0,
        count,
        /** The step whose tray is open, or null. */
        tray: null,
        /** The tray x-trap holds: it follows `tray` once that tray is on screen. */
        trapped: null,

        init() {
            // The tray belongs to the phone layout, which a wide window hides. Left open there, it would keep the page
            // from scrolling with nothing on screen to close.
            widened = () => {
                if (wide.matches) {
                    this.shut();
                }
            };
            wide.addEventListener('change', widened);
        },

        destroy() {
            wide.removeEventListener('change', widened);
        },

        /** Shows a step, going round from either end. */
        pick(index) {
            this.step = (index + this.count) % this.count;
        },

        /** The same from the keyboard, which takes the focus along to the step's tab. */
        go(index) {
            this.pick(index);
            this.$root.querySelectorAll('[role=tab]')[this.step].focus();
        },

        /** Where a finger went down on the cards. A swipe from the very edge of the screen is the phone's Back gesture. */
        swipeStart(event) {
            const { clientX: x, clientY: y } = event.changedTouches[0];
            touch = x < 24 || x > window.innerWidth - 24 ? null : { x, y };
        },

        /** A mostly sideways swipe moves one card along, stopping at the first and the last. */
        swipeEnd(event) {
            if (! touch) {
                return;
            }

            const dx = event.changedTouches[0].clientX - touch.x;
            const dy = event.changedTouches[0].clientY - touch.y;
            touch = null;

            if (Math.abs(dx) > 50 && Math.abs(dx) > 1.5 * Math.abs(dy)) {
                this.step = Math.min(Math.max(this.step + (dx < 0 ? 1 : -1), 0), this.count - 1);
            }
        },

        openTray(index, button) {
            opener = button;
            this.tray = index;
            // Alpine shows the tray on the next frame, and x-trap starts 15ms after it is told to. Telling it two frames on,
            // when the tray is on screen, keeps a slow frame from leaving the focus on the page behind.
            requestAnimationFrame(() => requestAnimationFrame(() => (this.trapped = this.tray)));
        },

        /** Takes any tray down, and lets x-trap go of it. */
        shut() {
            this.tray = null;
            this.trapped = null;
        },

        /** Closes the tray, and gives the focus back to the button that opened it once x-trap has let go of it. */
        closeTray() {
            if (this.tray === null) {
                return;
            }

            this.shut();
            this.$nextTick(() => opener?.focus({ preventScroll: true }));
        },

        /** Register Now: down to the form, adding no step to the Back button, with the focus on the form's heading. */
        toForm() {
            this.shut();
            const form = document.getElementById('signup-form');
            const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            // After x-trap has let go: while a tray is open it stops the page scrolling.
            this.$nextTick(() => {
                form.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
                form.querySelector('h1').focus({ preventScroll: true });
            });
        },
    };
};
