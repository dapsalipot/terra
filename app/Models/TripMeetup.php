<?php

namespace App\Models;

use App\Models\Concerns\LocatedInMunicipality;
use App\Support\GoogleMaps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class TripMeetup extends Model
{
    use LocatedInMunicipality;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float'];
    }

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    /**
     * "18:30", whatever the driver stored. MySQL's TIME column reads back as 18:30:00
     * while SQLite keeps the raw 18:30 it was given, so never render `time` directly.
     */
    public function getTimeLabelAttribute(): ?string
    {
        return $this->time ? substr($this->time, 0, 5) : null;
    }

    public function hasPin(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }

    /** A map of the pin for an iframe: the Embed API when GOOGLE_MAPS_KEY is set, the keyless embed otherwise. */
    public function getMapEmbedUrlAttribute(): ?string
    {
        return $this->hasPin() ? GoogleMaps::embedUrl($this->lat, $this->lng) : null;
    }

    /** Turn-by-turn from where the person is: to the pin, else to the address, else none. */
    public function getDirectionsLinkAttribute(): ?string
    {
        return GoogleMaps::directionsUrl($this->lat, $this->lng, $this->fullAddress());
    }

    /** Deep link that opens the native Maps app on mobile. */
    public function getMapLinkAttribute(): ?string
    {
        if (! $this->hasPin()) {
            $where = $this->fullAddress();

            return $where ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($where) : null;
        }

        return 'https://www.google.com/maps/search/?api=1&query='.$this->lat.','.$this->lng;
    }
}
