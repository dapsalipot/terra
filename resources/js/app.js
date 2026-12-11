import './bootstrap';
import coach from './coach';
import dateRange from './date-range';
import joinForm from './join-form';
import { jump, jumps } from './jump';
import pinPicker from './pin-picker';
import shareMap from './share-map';
import shareTrip from './share-trip';
import { signupIntro, signupTour } from './signup-tour';
import spotPin from './spot-pin';
import spotSearch from './spot-search';
import { stepTabs } from './step-tabs';
import tripList from './trip-list';

// Livewire brings Alpine and starts it once the page is read, after this file has run.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('coach', coach);
    window.Alpine.data('dateRange', dateRange);
    window.Alpine.data('joinForm', joinForm);
    window.Alpine.data('pinPicker', pinPicker);
    window.Alpine.data('shareMap', shareMap);
    window.Alpine.data('shareTrip', shareTrip);
    window.Alpine.data('signupTour', signupTour);
    window.Alpine.data('signupIntro', signupIntro);
    window.Alpine.data('stepTabs', stepTabs);
    window.Alpine.data('spotPin', spotPin);
    window.Alpine.data('spotSearch', spotSearch);
    window.Alpine.data('tripList', tripList);

    // For a pop-up's focus trap. x-show shows an element on the next frame, but x-trap starts 15ms after it is told to,
    // so on a slow frame it would start on a pop-up still hidden and leave the focus on the page behind. $afterShow runs
    // its callback two frames on, when the pop-up is on screen.
    window.Alpine.magic('jumps', () => jumps);
    window.Alpine.magic('jump', () => jump);
    window.Alpine.magic('afterShow', () => (callback) => requestAnimationFrame(() => requestAnimationFrame(callback)));
});

// Numbers that count up the first time they scroll into view. Without JS the real figure is already in the markup.
const countUp = (el) => {
    const target = Number(el.dataset.count);
    if (! Number.isFinite(target) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const start = performance.now();
    const tick = (now) => {
        const t = Math.min((now - start) / 1300, 1);
        el.textContent = Math.round(target * (1 - Math.pow(1 - t, 4))).toLocaleString();
        if (t < 1) requestAnimationFrame(tick);
    };

    el.textContent = '0';
    requestAnimationFrame(tick);
};

const countObserver = new IntersectionObserver(
    (entries) => entries.forEach((e) => {
        if (e.isIntersecting) {
            countUp(e.target);
            countObserver.unobserve(e.target);
        }
    }),
    { threshold: 0.6 },
);

const observeCounts = () => document.querySelectorAll('[data-count]').forEach((el) => countObserver.observe(el));

observeCounts();
document.addEventListener('livewire:navigated', observeCounts);
