<?php

namespace App\Support;

/**
 * Lines a host can tap to say why people should join them, so most hosts never have to write one from nothing.
 *
 * They are ideas, not a fixed list like Vibes: a host can still write their own, and a line they tapped is stored as the same
 * text they would have typed, so nothing downstream knows the difference. Each fits the 80 characters a line may have.
 */
class HostHighlights
{
    /** The most lines a host shows. */
    public const MAX = 3;

    /** The longest a line can be. */
    public const LENGTH = 80;

    /** @var list<string> */
    public const IDEAS = [
        'Small groups, never more than 10',
        'Guides who carry first aid and know the area',
        'A good meal waiting at the end',
        'Beginners welcome, we set an easy pace',
        'Stops at the best viewpoints for photos',
        'Clear itinerary and honest prices',
        'A plan B when the weather turns',
        'Early starts, back before the heat',
        'Pickup arranged from the city',
        'Gear tips before every trip',
    ];
}
