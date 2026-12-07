import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/Livewire/**/*.php',
    ],

    theme: {
        extend: {
            colors: {
                sand: '#F1EBDD',
                canvas: '#FBF9F4',
                surface: '#FFFFFF',
                pine: '#2C3826',
                moss: '#5E6B44',
                ink: '#1F1C15',
                // The quiet grey for a description under a title. A solid colour, not ink at some opacity, so it is
                // the same on a white page and on an off-white card: 4.7:1 on canvas, 4.8:1 on white, the quietest that is still legible.
                'ink-soft': '#73706A',
                terra: '#BC4B26',
                amber: '#A8761F',
                // Text-safe siblings of amber and terra. On their own tints the brand tones read 3.2:1 and
                // 4.1:1, which is fine for a dot or an icon but not for words; these are the same hues
                // pulled toward ink until the smallest text clears 4.5:1 on canvas, sand and the tint.
                'amber-deep': '#7F5B1C',
                'terra-deep': '#9D4223',
                cream: '#F7F4EC',
                // A neutral light grey with no yellow in it, for the pricing step: white cards sit on it, where everywhere else
                // they sit on the warm canvas. Text straight on it needs ink/75 or darker (ink-soft is 4.4:1 here); on a white card
                // ink-soft is fine.
                fog: '#F2F3F5',
            },
            // Tailwind's own scale is in fives. These three are the tints and hairlines the markup has always named
            // (`bg-moss/12`, `border-ink/8`); without them each of those classes made no CSS at all.
            opacity: {
                6: '0.06',
                8: '0.08',
                12: '0.12',
            },
            fontFamily: {
                sans: ['Geist', 'ui-sans-serif', 'system-ui', '-apple-system', '"Segoe UI"', 'Roboto', '"Helvetica Neue"', 'Arial', 'sans-serif'],
                // Terra has no serif. The key stays so a stray font-serif lands on the sans, not on Georgia.
                serif: ['Geist', 'ui-sans-serif', 'system-ui', '-apple-system', '"Segoe UI"', 'Roboto', '"Helvetica Neue"', 'Arial', 'sans-serif'],
                // The logo's word only (lowercase Fredoka SemiBold beside the signpost). Everything else is Geist.
                brand: ['Fredoka', 'Geist', 'ui-rounded', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                mono: ['ui-monospace', 'Menlo', 'monospace'],
            },
        },
    },

    plugins: [forms],
};
