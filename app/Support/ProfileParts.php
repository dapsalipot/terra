<?php

namespace App\Support;

/**
 * The five things a host sets on their page, in the order they are filled in, and where each one shows up for a joiner.
 *
 * The list of parts, the editor and the "shown on" marks all read this, so they cannot disagree about what a detail is for.
 * What each place draws was read off the views: the public page (hosts/show), the directory card (components/host-card) and the
 * "Hosted by" box on a trip page (trips/show). A place missing from a part's `where` does not draw it at all.
 *
 * The top of the page is one part, not four: the cover, photo, name, handle, town, tagline, colour and pattern are drawn together
 * on the public page, so they are edited together, on a copy of it.
 */
class ProfileParts
{
    /** place => label. Where a host's details are drawn for a joiner. */
    public const PLACES = [
        'page' => 'Your page',
        'card' => 'Directory card',
        'trip' => 'Trip pages',
    ];

    /**
     * part => title, what it is for, the 24px icon (the inside of an svg), the completeness items it fills in, and what each
     * place draws of it.
     */
    public const CATALOG = [
        'top' => [
            'title' => 'Top of your page',
            'blurb' => 'The cover, your photo, name, tagline and town, in your colour and pattern. Tap anything to change it.',
            'icon' => '<path d="M12 12.6a3.7 3.7 0 1 0 0-7.4 3.7 3.7 0 0 0 0 7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2"/>',
            'items' => ['avatar', 'cover', 'tagline', 'location'],
            'where' => [
                'page' => 'All of it, across the top: the cover, your photo, name and @handle, your town and tagline. Your colour tints the tagline, tags and tabs, and the pattern sits behind the whole page.',
                'card' => 'Your cover across the top with your photo and name on it, then your @handle, town and tagline. Your colour is on the tags, and stands in for the cover until you add one.',
                'trip' => 'Your photo beside your cover in the “Hosted by” box, with your name, tagline and town. Your colour is on the tags, and stands in for the cover until you add one.',
            ],
        ],
        'about' => [
            'title' => 'About you',
            'blurb' => 'A few sentences on who you are and how you run trips.',
            'icon' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
            'items' => ['bio'],
            'where' => [
                'page' => 'Under your tagline, and again on the About tab.',
                'card' => 'Stands in for your tagline until you write one.',
            ],
        ],
        'vibes' => [
            'title' => 'How your trips feel',
            'blurb' => 'When several hosts run the same hike, this is what joiners choose between.',
            'icon' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 16l.7 1.8L21.5 18.5l-1.8.7L19 21l-.7-1.8-1.8-.7 1.8-.7z"/>',
            'items' => ['vibes'],
            'where' => [
                'page' => 'All of them, as tags under your name.',
                'card' => 'The first three, as tags.',
                'trip' => 'All of them, as tags in the “Hosted by” box.',
            ],
        ],
        'why' => [
            'title' => 'Why join you',
            'blurb' => 'Up to three short reasons, shown as a checklist.',
            'icon' => '<path d="M4 7.5l1.8 1.8L9 6M4 16.5l1.8 1.8L9 15M12.5 8h7.5M12.5 17h7.5"/>',
            'items' => ['highlights'],
            'where' => [
                'page' => 'A checklist under your bio.',
                'trip' => 'A checklist in the “Hosted by” box.',
            ],
        ],
        'links' => [
            'title' => 'Links',
            'blurb' => 'So people can see you are real. One is enough.',
            'icon' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
            'items' => ['links'],
            'where' => [
                'page' => 'Buttons under your details, above the tabs.',
            ],
        ],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::CATALOG);
    }

    /** @return list<string> the places that draw anything of this part */
    public static function shows(string $part): array
    {
        return array_keys(self::CATALOG[$part]['where'] ?? []);
    }

    /** The part a completeness item is filled in on, for the list of what is missing. */
    public static function partOf(string $item): ?string
    {
        foreach (self::CATALOG as $key => $part) {
            if (in_array($item, $part['items'], true)) {
                return $key;
            }
        }

        return null;
    }
}
