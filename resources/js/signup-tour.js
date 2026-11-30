/**
 * The sign-up page's tour in the photo column. Its steps are tabs: a click or an arrow key shows one.
 */
export const signupTour = (count) => ({
    step: 0,
    count,

    /** Shows a step, going round from either end. */
    pick(index) {
        this.step = (index + this.count) % this.count;
    },

    /** The same from the keyboard, which takes the focus along to the step's tab. */
    go(index) {
        this.pick(index);
        // The tabs are always on the page, so there is nothing to wait for before moving the focus.
        this.$root.querySelectorAll('[role=tab]')[this.step].focus();
    },
});
