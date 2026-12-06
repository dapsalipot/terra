<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TripDestination extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['days' => 'array', 'day_notes' => 'array'];
    }

    /**
     * One note for each day, in the day's order. A day with none, or a stop saved before notes existed, reads as ''.
     *
     * @param  array<int, string>|null  $days
     * @param  array<int, string>|null  $notes
     * @return list<string>
     */
    public static function alignNotes(?array $days, ?array $notes): array
    {
        $notes = array_values($notes ?? []);

        return array_map(fn ($d) => trim((string) ($notes[$d] ?? '')), array_keys(array_values($days ?? [])));
    }

    /** This stop's notes, aligned with its days. */
    public function dayNotes(): array
    {
        return self::alignNotes($this->days, $this->day_notes);
    }

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function place()
    {
        return $this->belongsTo(Place::class);
    }

    /** Trail detail for this stop. Only hikes have one. */
    public function hikeDetail()
    {
        return $this->hasOne(TripHikeDetail::class);
    }

    public function isHike(): bool
    {
        return $this->place?->category === 'hike';
    }
}
