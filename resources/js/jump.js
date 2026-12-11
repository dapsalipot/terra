/**
 * The sections a page offers the Actions tray to jump to. A section marks itself with `data-jump="Label"` and `data-jump-icon`,
 * and is either something to scroll to and focus (it has an id and tabindex="-1") or a sheet to open, which it names in
 * `data-jump-open` as a window event the sheet listens for. The list is read from the page each time the tray opens, because
 * the page changes under Livewire (a paid booking has no Pay) and the tray, which lives in the layout, does not.
 */
const icons = {
    pass: 'M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4zM14.5 6v12',
    pin: 'M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11zM12 7.6a2.4 2.4 0 1 0 0 4.8 2.4 2.4 0 0 0 0-4.8z',
    people: 'M9 5.2a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 0 0 0-6.4zM3.4 19.6c0-3.1 2.5-5 5.6-5s5.6 1.9 5.6 5M15.6 5.4a3 3 0 0 1 0 6M17.4 14.9c2 .5 3.2 2.1 3.2 4.7',
    trip: 'M9 5 4.5 7v12L9 17l6 2 4.5-2V5L15 7zM9 5v12M15 7v12',
    card: 'M5 6h14a1.5 1.5 0 0 1 1.5 1.5v9A1.5 1.5 0 0 1 19 18H5a1.5 1.5 0 0 1-1.5-1.5v-9A1.5 1.5 0 0 1 5 6zM3.5 10.5h17M7 14.8h3',
    check: 'M5 12.5l4.5 4.5L19 7.5',
    calendar: 'M5 6.5h14a1.5 1.5 0 0 1 1.5 1.5v10.5A1.5 1.5 0 0 1 19 20H5a1.5 1.5 0 0 1-1.5-1.5V8A1.5 1.5 0 0 1 5 6.5zM3.5 10.5h17M8 4v4M16 4v4',
};

export const jumps = () => [...document.querySelectorAll('[data-jump]')].map((el) => ({
    label: el.dataset.jump,
    icon: icons[el.dataset.jumpIcon] ?? icons.pin,
    id: el.id,
    open: el.dataset.jumpOpen ?? '',
}));

/** Takes the reader to a section: scrolls it into view under the sticky bar, moves the focus into it, and rings it for a moment. */
export const jump = ({ id, open }) => {
    if (open) return window.dispatchEvent(new CustomEvent(open));

    const el = document.getElementById(id);
    if (! el) return;

    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    el.scrollIntoView({ block: 'start', behavior: still ? 'auto' : 'smooth' });
    el.focus({ preventScroll: true });

    // The ring is what shows a touch user where they landed: a script's focus draws no ring after a tap.
    el.classList.remove('jump-flash');
    void el.offsetWidth;
    el.classList.add('jump-flash');
    el.addEventListener('animationend', () => el.classList.remove('jump-flash'), { once: true });
};
