<?php

use Illuminate\Console\Scheduling\Schedule;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

/*
 * Livewire keeps its own copy of every file a visitor uploads, photo IDs included, and removes a day-old one only when
 * somebody else's upload finishes. On a quiet site that is never, so a scheduled sweep does it.
 */

/** A file in Livewire's temporary folder that was last touched `$hours` ago. */
function temporaryUpload(string $name, int $hours): string
{
    $storage = FileUploadConfiguration::storage();
    $path = FileUploadConfiguration::path($name);

    $storage->put($path, 'photo');
    touch($storage->path($path), now()->subHours($hours)->timestamp);

    return $path;
}

it('removes a temporary upload that is over a day old and keeps a newer one', function () {
    $old = temporaryUpload('id-old.png', 25);
    $fresh = temporaryUpload('id-fresh.png', 2);

    $this->artisan('uploads:purge')->expectsOutput('Removed 1 temporary upload(s).')->assertSuccessful();

    $storage = FileUploadConfiguration::storage();
    expect($storage->exists($old))->toBeFalse()
        ->and($storage->exists($fresh))->toBeTrue();
});

it('runs every hour', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'uploads:purge'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *');
});
