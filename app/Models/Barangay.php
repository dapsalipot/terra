<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A barangay of the Philippine Standard Geographic Code, in a city or municipality. Loaded by `php artisan psgc:sync`. */
class Barangay extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
