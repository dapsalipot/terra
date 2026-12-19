<?php

namespace App\Support;

use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What goes on a trip's story card, which resources/js/share-trip.js draws on the viewer's device: a host's card for a
 * trip they run, or a joiner's for a trip they have been on. Every figure is the trip's own, and one its host never filled
 * in is left out, never shown as 0 or a dash. It holds the viewer's first name, so it goes into a page with @js only.
 */
class TripCard
{
    /** Figures in a row. */
    private const ROW = 3;

    /**
     * @param  'host'|'joiner'  $as
     * @return array<string, mixed>
     */
    public static function data(Trip $trip, ?User $viewer, string $as, ?Reservation $booking = null): array
    {
        $place = $trip->loadMissing('place.municipality')->place;
        $departure = $booking?->departure ?? $trip->departure;
        $joiners = $departure ? (int) $departure->reservations()->where('status', 'confirmed')->sum('party_size') : 0;
        $trail = self::trailFigures($trip);
        $figures = [...$trail, ...self::tripFigures($departure, $joiners)];
        $date = $departure ? self::dateLine($departure) : '';
        $host = (string) $trip->host?->name;
        $name = $as === 'joiner' ? self::firstName($viewer, $booking) : null;
        $others = max(0, $joiners - ($booking?->party_size ?? 1));
        $province = $place?->province;

        return [
            'as' => $as,
            'premium' => (bool) $viewer?->isPremium(),
            'slug' => $trip->slug,
            'title' => $trip->title,
            'place' => (string) $place?->name,
            'name' => $name,
            'where' => implode(', ', array_filter([$place?->locationLabel(), $place?->country])),
            'date' => $date,
            'top' => $as === 'host' ? 'HOSTED BY '.Str::upper($host).' · '.$date : ($name ? Str::upper($name).' · '.$date : $date),
            'line' => $as === 'host'
                ? 'Hosted by '.$host.($joiners ? ', '.self::joiners($joiners) : '')
                : ($name ? $name.', with ' : 'With ').$host.($others ? ' and '.$others.' other '.Str::plural('joiner', $others) : ''),
            'host' => $host,
            'joiners' => $joiners,
            'trail' => $trail !== [],
            'figures' => array_slice($figures, 0, self::ROW),
            'more' => array_slice($figures, self::ROW, self::ROW),
            // Their passport stamp for this booking, drawn onto the picture. None on a host's card, or on a guest booking.
            'stamp' => $as === 'joiner' && $booking ? PassportStamps::forBooking($booking) : null,
            'outline' => $province ? (collect(Provinces::paths())->firstWhere('key', $province)['d'] ?? null) : null,
            // Only a cover the host uploaded: the trip page's stock picture is not this trip.
            'cover' => $trip->cover_photo ? Storage::disk('public')->url($trip->cover_photo) : null,
        ];
    }

    /** The host of a published trip that has a date. */
    public static function hostMay(?User $viewer, Trip $trip): bool
    {
        return $viewer !== null && $viewer->id === $trip->host_id && $trip->status === 'published' && $trip->departure !== null;
    }

    /** A joiner whose booking is confirmed, on a trip that has run. */
    public static function joinerMay(?Reservation $booking): bool
    {
        return $booking?->status === 'confirmed' && $booking->departure?->status === 'completed';
    }

    /** @return list<array{label: string, value: string}> */
    private static function trailFigures(Trip $trip): array
    {
        $trail = TrailStats::forTrip($trip);

        return array_values(array_filter([
            $trail['peak'] ? ['label' => 'Summit', 'value' => number_format($trail['peak']).' m'] : null,
            $trail['distance'] ? ['label' => 'Distance', 'value' => self::decimal($trail['distance']).' km'] : null,
            $trail['ascent'] ? ['label' => 'Climbed', 'value' => number_format($trail['ascent']).' m'] : null,
            $trail['hours'] ? ['label' => 'Time', 'value' => self::decimal($trail['hours']).' h'] : null,
            $trail['difficulty'] ? ['label' => 'Difficulty', 'value' => $trail['difficulty'].' / 9'] : null,
        ]));
    }

    /** What every trip has, after its trail figures: how many days it ran, and how many joined. */
    private static function tripFigures(?TripDeparture $departure, int $joiners): array
    {
        return array_values(array_filter([
            $departure?->isMultiDay() ? ['label' => 'Days', 'value' => (string) $departure->spanDays()] : null,
            $joiners ? ['label' => 'With', 'value' => self::joiners($joiners)] : null,
        ]));
    }

    /** "14 DEC 2026", "14–16 DEC 2026" or "30 DEC – 2 JAN 2027". */
    private static function dateLine(TripDeparture $departure): string
    {
        [$from, $to] = [$departure->starts_at, $departure->ends_at];

        return Str::upper(match (true) {
            ! $departure->isMultiDay() => $from->format('j M Y'),
            $from->format('Y-m') === $to->format('Y-m') => $from->format('j').'–'.$to->format('j M Y'),
            default => $from->format('j M').' – '.$to->format('j M Y'),
        });
    }

    /** The booking's first name, else the account's, else the first word of its name. */
    private static function firstName(?User $viewer, ?Reservation $booking): ?string
    {
        return $booking?->contact_first_name ?: $viewer?->first_name ?: strtok(trim((string) $viewer?->name), ' ') ?: null;
    }

    private static function joiners(int $count): string
    {
        return $count.' '.Str::plural('joiner', $count);
    }

    /** One decimal, and none for a whole number: 14.2, 9.5, 9. */
    private static function decimal(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1), '0'), '.');
    }
}
