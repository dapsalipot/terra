<?php

namespace App\Support;

use App\Models\User;

/**
 * What goes on a traveler's share picture, which resources/js/share-map.js draws on their device. It matches their
 * map: a free picture fills the latest 3 trips and stripes the rest. It carries figures only, never a trip.
 */
class SharePicture
{
    /** @return array{premium: bool, heading: string, summary: string, filled: array<string, int>, locked: list<string>, stats: list<array{label: string, value: string}>} */
    public static function data(User $user): array
    {
        $map = VisitedProvinces::mapFor($user);
        $totals = TrailStats::summarise(VisitedProvinces::allTrips($user));
        $premium = $user->isPremium();

        $stats = [
            ['label' => 'Trips', 'value' => (string) $totals['trips']],
            ['label' => 'Days', 'value' => (string) $totals['days']],
        ];

        // Premium adds the trail figures, where any host filled them in.
        if ($premium && $totals['ascent']) {
            $stats[] = ['label' => 'Climbed', 'value' => number_format($totals['ascent']).' m'];
        }

        if ($premium && $totals['peak']) {
            $stats[] = ['label' => 'Highest', 'value' => number_format($totals['peak']).' m'];
        }

        $first = $user->first_name ?: strtok(trim((string) $user->name), ' ');

        return [
            'premium' => $premium,
            'heading' => $first ? "{$first}'s Philippines" : 'My Philippines',
            'summary' => $map['total'].' of '.count(Provinces::keys()).' provinces',
            'filled' => $map['counts'],
            'locked' => $map['locked'],
            'stats' => $stats,
        ];
    }
}
