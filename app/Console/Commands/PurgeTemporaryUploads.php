<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

class PurgeTemporaryUploads extends Command
{
    protected $signature = 'uploads:purge';

    protected $description = 'Delete Livewire temporary uploads, photo IDs among them, that are over a day old.';

    /**
     * Livewire does this itself, but only when somebody else's upload finishes, so on a quiet site a photo ID can sit
     * in storage for weeks. Same rule as Livewire's: a file untouched for a day goes.
     */
    public function handle(): int
    {
        // A bucket expires them with its own lifecycle rule, as Livewire's docs say to set up.
        if (FileUploadConfiguration::isUsingS3()) {
            $this->info('Temporary uploads are on S3, which expires them itself.');

            return self::SUCCESS;
        }

        $storage = FileUploadConfiguration::storage();
        $cutoff = now()->subDay()->timestamp;
        $removed = 0;

        foreach ($storage->allFiles(FileUploadConfiguration::path()) as $file) {
            if ($storage->exists($file) && $storage->lastModified($file) < $cutoff) {
                $storage->delete($file);
                $removed++;
            }
        }

        $this->info("Removed {$removed} temporary upload(s).");

        return self::SUCCESS;
    }
}
