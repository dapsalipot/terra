<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone a joiner saves once, to pick on a booking instead of typing them again.
 * The booking copies the name and number onto the traveller, so editing or deleting a saved contact never changes a booking.
 */
class EmergencyContact extends Model
{
    protected $fillable = ['user_id', 'name', 'phone', 'relationship'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A user's saved contacts, oldest first, so the first one saved stays the first offered. */
    public static function savedBy(?User $user)
    {
        return $user ? static::where('user_id', $user->id)->orderBy('id')->get() : collect();
    }
}
