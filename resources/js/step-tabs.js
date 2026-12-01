/**
 * Steps shown one at a time as tabs: a tap or an arrow key shows one, and nothing moves by itself. The home page's
 * feature tabs use it as it is; the phone sign-up's first screen builds on it.
 */
export const stepTabs = (count) => ({
    step: 0,
    count,

    /** Shows a step, going round from either end. */
    pick(index) {
        this.step = (index + this.count) % this.count;
    },

    /** The same from the keyboard, which takes the focus along to the step's tab. */
    go(index) {
        this.pick(index);
        this.$root.querySelectorAll('[role=tab]')[this.step].focus();
    },
});
