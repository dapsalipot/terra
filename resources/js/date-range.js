/**
 * One calendar for a whole list of date ranges.
 *
 * A host with six departures does not want six calendars, or twelve date boxes. The list shares one sheet: a tap on a row's dates
 * opens it for that row, a first tap picks the first day, a second the last, and the pair goes to the component in a single request.
 * A one-day trip is the first day and Done.
 *
 * Days are 'YYYY-MM-DD' strings and nothing else, never a Date held in the browser's zone, so a phone set to another time zone, or a
 * clock change, cannot move a departure by a day. The arithmetic runs on UTC midnights and goes straight back to text.
 */

const DAY = 86_400_000;
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const WEEKDAYS_LONG = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

const ms = (day) => {
    const [y, m, d] = day.split('-').map(Number);

    return Date.UTC(y, m - 1, d);
};
const iso = (time) => new Date(time).toISOString().slice(0, 10);
const shift = (day, n) => iso(ms(day) + n * DAY);
const firstOf = (day) => `${day.slice(0, 7)}-01`;
const monthsOn = (day, n) => {
    const [y, m] = day.split('-').map(Number);

    return iso(Date.UTC(y, m - 1 + n, 1));
};
const daysIn = (day) => {
    const [y, m] = day.split('-').map(Number);

    return new Date(Date.UTC(y, m, 0)).getUTCDate();
};
// Monday is 0: the host console's own calendar starts its week there.
const weekday = (day) => (new Date(ms(day)).getUTCDay() + 6) % 7;
const length = (first, last) => Math.round((ms(last) - ms(first)) / DAY) + 1;
const clean = (value) => {
    const day = String(value ?? '').slice(0, 10);

    return /^\d{4}-\d{2}-\d{2}$/.test(day) ? day : '';
};

const short = (day) => `${Number(day.slice(8))} ${MONTHS[Number(day.slice(5, 7)) - 1].slice(0, 3)}`;
const withWeekday = (day) => `${WEEKDAYS[weekday(day)]} ${short(day)}`;
const plural = (n) => `${n} ${n === 1 ? 'day' : 'days'}`;

/**
 * A range as the row says it, in two lines: "8 – 10 Dec" over "Tue – Thu · 3 days". The year is left off while it is this year's,
 * so a phone's narrow row holds the part a host reads; the weekdays are there to catch a date typed against the wrong week.
 */
export const describe = (start, end, year) => {
    if (!start) {
        return { dates: '', meta: '' };
    }

    const last = end && ms(end) > ms(start) ? end : start;
    const sameMonth = start.slice(0, 7) === last.slice(0, 7);
    const tag = last.slice(0, 4) === String(year) ? '' : ` ${last.slice(0, 4)}`;

    let dates = short(start);
    if (last !== start) {
        dates = sameMonth ? `${Number(start.slice(8))} – ${short(last)}` : `${short(start)} – ${short(last)}`;
    }

    const days = WEEKDAYS[weekday(start)] + (last === start ? '' : ` – ${WEEKDAYS[weekday(last)]}`);

    return { dates: dates + tag, meta: `${days} · ${plural(length(start, last))}` };
};

export default ({ model, startKey, endKey, min, today }) => ({
    model,
    startKey,
    endKey,
    // The earliest day that can be picked, and today (the server's, so a phone with a wrong clock agrees with the page).
    min,
    today,

    // The sheet: shown, and (a beat later, once it is on screen) holding the focus.
    sheet: false,
    held: false,
    // The row it is open for.
    row: null,
    // The pick in progress. Nothing reaches the form until the range is complete or Done is pressed, and Escape drops it.
    start: '',
    end: '',
    // What the next tap sets: the first day, or the last.
    target: 'start',
    // The month on show (its first day), the day the keyboard is on, and the day the pointer is over.
    month: firstOf(min),
    cursor: '',
    hover: '',

    path(row, key) {
        return `${this.model}.${row}.${key}`;
    },

    read(row, key) {
        return clean(this.$wire.$get(this.path(row, key)));
    },

    /** What a row's dates field says. Read from the form itself, so a removed row can never leave another with its words. */
    label(row) {
        return describe(this.read(row, this.startKey), this.read(row, this.endKey), this.today.slice(0, 4));
    },

    show(row) {
        this.row = row;
        this.start = this.read(row, this.startKey);
        this.end = this.read(row, this.endKey);
        if (this.end && this.end <= this.start) {
            this.end = '';
        }
        this.target = 'start';
        this.hover = '';
        this.month = firstOf(this.start && this.enabled(this.start) ? this.start : this.min);
        this.cursor = '';
        this.settle();
        this.sheet = true;
    },

    close() {
        this.sheet = false;
    },

    /**
     * x-trap starts 15ms after the sheet says it holds the focus, and puts it on the first thing it can reach, which is the Starts box.
     * A host who opens a calendar wants to be on its days, so this moves it there once the trap has started.
     */
    land() {
        setTimeout(() => document.querySelector(`[data-date-sheet] [data-day="${this.cursor}"]`)?.focus(), 30);
    },

    enabled(day) {
        return Boolean(day) && day >= this.min;
    },

    /** The first day that can be picked in the month on show, if there is one. */
    firstEnabled() {
        const first = this.month > this.min ? this.month : this.min;

        return first.slice(0, 7) === this.month.slice(0, 7) ? first : '';
    },

    /** Puts the keyboard's day somewhere the month on show can reach: where it was, the first day of the pick, or the first open day. */
    settle() {
        const here = (day) => day && day.slice(0, 7) === this.month.slice(0, 7) && this.enabled(day);

        this.cursor = [this.cursor, this.start, this.firstEnabled()].find(here) ?? '';
    },

    go(n) {
        this.month = monthsOn(this.month, n);
        this.hover = '';
        this.settle();
    },

    get canGoBack() {
        // The day before the month on show is the last day of the one before it.
        return Boolean(this.month) && shift(this.month, -1) >= this.min;
    },

    aim(which) {
        if (which === 'end' && !this.start) {
            return;
        }

        this.target = which;
    },

    pick(day) {
        if (!this.enabled(day)) {
            return;
        }

        this.cursor = day;

        if (this.target === 'end' && this.start && day >= this.start) {
            // The same day twice is a trip of one day.
            this.end = day === this.start ? '' : day;
            this.commit();

            return;
        }

        this.start = day;
        this.end = '';
        this.target = 'end';

        // The first day can be one of the neighbouring month's, and the last day is picked in its own month.
        if (this.outside(day)) {
            this.month = firstOf(day);
            this.hover = '';
            this.settle();
        }
    },

    /** Writes the pick to the form, both days in the one request, and shuts the sheet. */
    commit() {
        const { row, start, end } = this;

        if (start && (start !== this.read(row, this.startKey) || end !== this.read(row, this.endKey))) {
            // Not live: the end waits and goes with the start's request.
            this.$wire.$set(this.path(row, this.endKey), end, false);
            this.$wire.$set(this.path(row, this.startKey), start);
        }

        this.close();
    },

    move(event, day) {
        const steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
        let to = null;

        if (event.key in steps) {
            to = shift(day, steps[event.key]);
        } else if (event.key === 'Home') {
            to = shift(day, -weekday(day));
        } else if (event.key === 'End') {
            to = shift(day, 6 - weekday(day));
        } else if (event.key === 'PageUp' || event.key === 'PageDown') {
            const first = monthsOn(day, event.key === 'PageUp' ? -1 : 1);
            to = `${first.slice(0, 8)}${String(Math.min(Number(day.slice(8)), daysIn(first))).padStart(2, '0')}`;
        }

        if (!to) {
            return;
        }

        event.preventDefault();
        to = to < this.min ? this.min : to;
        this.cursor = to;
        this.month = firstOf(to);
        this.hover = this.target === 'end' ? to : '';
        this.$nextTick(() => document.querySelector(`[data-date-sheet] [data-day="${to}"]`)?.focus());
    },

    // ── what the sheet draws ────────────────────────────────────────

    get title() {
        return this.month ? `${MONTHS[Number(this.month.slice(5, 7)) - 1]} ${this.month.slice(0, 4)}` : '';
    },

    /**
     * Six weeks of seven, always, so the sheet does not change height from one month to the next and the month arrows stay where the
     * thumb left them. The days either side of the month are drawn too, a little lighter, and can be picked: a trip from the 28th to
     * the 2nd does not need a page turn between its two days.
     */
    get weeks() {
        if (!this.month) {
            return [];
        }

        const lead = weekday(this.month);

        return Array.from({ length: 6 }, (_, w) => Array.from({ length: 7 }, (_, d) => {
            const day = shift(this.month, w * 7 + d - lead);

            return { day, n: Number(day.slice(8)) };
        }));
    },

    /** The day the range runs to as far as the sheet can tell: the one picked, or the one under the pointer while it is still to pick. */
    get edge() {
        if (this.end) {
            return this.end;
        }

        return this.target === 'end' && this.start && this.hover > this.start ? this.hover : '';
    },

    /** first, last, only (a single day), between, or nothing. */
    kind(day) {
        if (!this.start || !day) {
            return '';
        }
        if (day === this.start) {
            return this.edge ? 'first' : 'only';
        }
        if (day === this.edge) {
            return 'last';
        }

        return this.edge && day > this.start && day < this.edge ? 'between' : '';
    },

    /** The last day is a drawn-in guess until it is tapped. */
    guess(day) {
        return this.kind(day) === 'last' && !this.end;
    },

    /** How a day's number is drawn: off (before the earliest day), guess, edge (a day the range starts or ends on), between, outer (a neighbouring month's) or plain. */
    tone(day) {
        if (!this.enabled(day)) {
            return 'off';
        }
        if (this.guess(day)) {
            return 'guess';
        }

        const kind = this.kind(day);

        if (['first', 'last', 'only'].includes(kind)) {
            return 'edge';
        }

        if (kind === 'between') {
            return 'between';
        }

        return this.outside(day) ? 'outer' : 'plain';
    },

    /** A day that belongs to the month before or after the one on show. */
    outside(day) {
        return day.slice(0, 7) !== this.month.slice(0, 7);
    },

    words(day) {
        const [y, m, d] = day.split('-').map(Number);

        return `${WEEKDAYS_LONG[weekday(day)]} ${d} ${MONTHS[m - 1]} ${y}`;
    },

    named(day) {
        return withWeekday(day);
    },

    get days() {
        return this.start ? length(this.start, this.end || this.start) : 0;
    },

    get hint() {
        if (!this.start) {
            return 'Pick the first day.';
        }
        if (this.target === 'end' && !this.end) {
            return 'Pick the last day, or tap Done for a one-day trip.';
        }

        return plural(this.days);
    },
});
