<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One place or province a joiner saved. */
class WishlistPlace extends Model
{
    protected $fillable = ['user_id', 'place_id', 'province'];

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
