<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * One time a host sent an ID and a selfie to be checked. `host_profiles.verified_at` is the answer the site reads; these rows are the
 * history behind it. The photos are on the private disk, under a folder per host, and only an admin route ever streams them.
 */
class HostVerification extends Model
{
    use HasFactory;

    public const ID_TYPES = [
        'philsys' => 'National ID (PhilSys)',
        'passport' => 'Passport',
        'drivers' => "Driver's licence",
        'umid' => 'UMID',
        'prc' => 'PRC ID',
        'postal' => 'Postal ID',
        'voters' => "Voter's ID",
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    /** Where a host's photos are kept on the private disk. */
    public static function folder(int $userId): string
    {
        return 'host-verifications/'.$userId;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function deletePhotos(): void
    {
        Storage::disk('local')->delete(array_filter([$this->id_path, $this->selfie_path]));

        $this->forceFill(['id_path' => null, 'selfie_path' => null])->save();
    }
}
