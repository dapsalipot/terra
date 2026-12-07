<?php

namespace App\Console\Commands;

use App\Services\PlaceImporter;
use Illuminate\Console\Command;
use JsonException;
use RuntimeException;

class ImportPlaces extends Command
{
    protected $signature = 'places:import {--path= : A folder holding municipalities.json, places.json and, if there is one, featured.json (default: resources/data/places)}';

    protected $description = 'Load the Philippine cities and municipalities, the named peaks, beaches, islands, waterfalls, caves, lakes and landmarks, and the hand-checked destinations into the database. Safe to run again.';

    public function handle(PlaceImporter $importer): int
    {
        try {
            $stats = $importer->run($this->option('path') ?: null);
        } catch (RuntimeException|JsonException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($stats as $figure => $count) {
            $this->line("{$figure}: {$count}");
        }

        return self::SUCCESS;
    }
}
