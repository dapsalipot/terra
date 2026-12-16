<?php

namespace App\Http\Controllers;

use App\Models\HostVerification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The only way to an ID photo: they are on the private disk, and the route is an admin's. */
class HostVerificationPhotoController extends Controller
{
    public function __invoke(HostVerification $verification, string $photo): StreamedResponse
    {
        $path = $photo === 'id' ? $verification->id_path : $verification->selfie_path;

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store']);
    }
}
