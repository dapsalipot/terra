<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A province of the Philippine Standard Geographic Code, with the App\Support\Provinces key it is drawn as. */
class Province extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
