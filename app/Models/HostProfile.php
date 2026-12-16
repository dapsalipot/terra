<?php

namespace App\Models;

use App\Support\Accents;
use App\Support\PaymentDetails;
use App\Support\Vibes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class HostProfile extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payment_methods' => 'array',
            'payments_ready' => 'boolean',
            'links' => 'array',
            'vibes' => 'array',
            'highlights' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every listing asks this column instead of reading each host's JSON, so it is never set by hand. A block, not an
        // arrow function: a saving listener that returns false cancels the save, and "not ready" is exactly false.
        static::saving(function (self $profile) {
            $profile->payments_ready = PaymentDetails::complete($profile->payment_methods);

            // The tick says the accounts were checked against the host's ID. Money going somewhere new has not been, so it goes;
            // switching off, removing or reordering adds nowhere. Here, so that no screen can skip it.
            if ($profile->exists && $profile->verified_at && ! $profile->isDirty('verified_at') && $profile->isDirty('payment_methods') && array_diff(
                PaymentDetails::destinations($profile->payment_methods),
                PaymentDetails::destinations(json_decode((string) $profile->getRawOriginal('payment_methods'), true)),
            )) {
                $profile->verified_at = null;
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** The city or municipality the host is based in; null until they pick one. */
    public function municipality()
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * Where the host is based as a joiner reads it: their town and province, else what they typed before the list
     * existed, else nothing.
     */
    public function baseLabel(): ?string
    {
        return $this->municipality?->label() ?? (filled($this->location) ? $this->location : null);
    }

    public function getCoverUrlAttribute(): ?string
    {
        return $this->cover_photo ? Storage::disk('public')->url($this->cover_photo) : null;
    }

    public function getAccentHexAttribute(): string
    {
        return Accents::hex($this->accent);
    }

    public function getAccentSoftAttribute(): string
    {
        return Accents::soft($this->accent);
    }

    public function getAccentTextAttribute(): string
    {
        return Accents::text($this->accent);
    }

    /** The host's vibes as key => label, in the order they chose. */
    public function vibeLabels(): array
    {
        return Vibes::resolve($this->vibes);
    }

    /** Their "why join us" lines, blanks dropped. */
    public function highlightLines(): array
    {
        return array_values(array_filter(array_map('trim', $this->highlights ?? [])));
    }

    /** The payment methods that are switched on: the ones joiners are shown and can pay to. */
    public function activePaymentMethods(): array
    {
        return PaymentDetails::active($this->payment_methods);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }
}
