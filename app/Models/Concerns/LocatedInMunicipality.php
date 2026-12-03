<?php

namespace App\Models\Concerns;

use App\Models\Municipality;

/**
 * For a row with an open `address` line that also names the city or municipality it is in (a pickup point or a saved
 * preset). The town and province come from the list; the line holds the rest.
 */
trait LocatedInMunicipality
{
    public function municipality()
    {
        return $this->belongsTo(Municipality::class);
    }

    /** "Rizal Park, Ermita, Manila City, Metro Manila": the open line, then the town and its province. Null when all are blank. */
    public function fullAddress(): ?string
    {
        $parts = array_filter([
            $this->address,
            $this->municipality?->name,
            $this->municipality?->provinceLabel(),
        ], fn ($part) => filled($part));

        return $parts === [] ? null : implode(', ', $parts);
    }
}
