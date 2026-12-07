<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A region of the Philippine Standard Geographic Code. Loaded by `php artisan psgc:sync`. */
class Region extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
