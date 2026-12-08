<?php

namespace App\Models;

use App\Models\Concerns\LocatedInMunicipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class HostMeetupPreset extends Model
{
    use LocatedInMunicipality;

    protected $guarded = [];

    /** The two lists a host keeps: where people are picked up, and where they are dropped back. */
    public const KINDS = ['pickup', 'dropoff'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'always_include' => 'boolean'];
    }

    public function scopeOfKind($query, string $kind)
    {
        return $query->where('kind', $kind);
    }

    /** The points a host has asked to join every new trip. */
    public function scopeAlways($query)
    {
        return $query->where('always_include', true);
    }

    public function host()
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }
}
