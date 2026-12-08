/**
 * The search under a trip's chosen pickup or drop-off points: a text box that lists the host's saved points as they type, and ends in
 * "add a new one".
 *
 * The options are drawn by the server, one row for each saved point the trip has not chosen yet, so they follow the host's list as the
 * trip changes. This only narrows them to what is typed and moves through them: the arrow keys, Enter and Escape of a combobox, with
 * the highlighted row named in `aria-activedescendant` so a screen reader reads it while the focus stays in the box.
 *
 * Choosing a saved point asks the form to add it; the last row asks the form for its "add a point" dialog, with the typed words as
 * the name.
 */
export default ({ kind }) => ({
    kind,
    query: '',
    open: false,
    /** The id of the highlighted row, or null. */
    active: null,

    /** Every row, the "add new" row last. */
    rows() {
        return [...this.$refs.list.querySelectorAll('[role="option"]')];
    },

    /** Whether a saved point's row matches what is typed: every word of it is somewhere in the name or the address. */
    fits(el) {
        if (el.dataset.new !== undefined) return true;

        const text = el.dataset.text || '';

        return this.query.toLowerCase().split(/\s+/).filter(Boolean).every((word) => text.includes(word));
    },

    /** The rows a host can reach now. */
    reachable() {
        return this.rows().filter((el) => this.fits(el));
    },

    /** What a screen reader hears as the list narrows. */
    status() {
        const saved = this.reachable().filter((el) => el.dataset.new === undefined).length;

        return saved === 1 ? '1 saved point matches.' : `${saved} saved points match.`;
    },

    show() {
        this.open = true;
    },

    hide() {
        this.open = false;
        this.active = null;
    },

    /** Typing narrows the list and highlights the first saved match, or "add new" when none match, so Enter does the likely thing. */
    typed() {
        this.open = true;
        this.$nextTick(() => {
            const rows = this.reachable();
            this.active = this.query.trim() === '' ? null : (rows[0]?.id ?? null);
        });
    },

    move(step) {
        if (! this.open) {
            this.open = true;
        }

        this.$nextTick(() => {
            const rows = this.reachable();
            if (! rows.length) return;

            const at = rows.findIndex((el) => el.id === this.active);
            const next = rows[Math.min(Math.max(at + step, 0), rows.length - 1)];

            this.active = next.id;
            next.scrollIntoView({ block: 'nearest' });
        });
    },

    /** Enter: the highlighted row. With nothing highlighted and words typed, a new point of that name. */
    enter() {
        const row = this.rows().find((el) => el.id === this.active);

        if (row) return this.choose(row);
        if (this.query.trim() !== '') return this.add();
    },

    choose(el) {
        if (el.dataset.new !== undefined) return this.add();

        this.$wire.addSpot(this.kind, Number(el.dataset.id));
        this.query = '';
        this.hide();
    },

    add() {
        this.$wire.dispatch('add-point', { kind: this.kind, name: this.query.trim() });
        this.query = '';
        this.hide();
    },

    /** Escape puts the list away and nothing else: it must not also reach a dialog or the page behind. */
    escape(event) {
        if (! this.open) return;

        event.stopPropagation();
        this.hide();
    },
});
