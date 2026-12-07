<?php

namespace App\Console\Commands;

use App\Services\PsgcSync;
use Illuminate\Console\Command;
use RuntimeException;

class SyncPsgc extends Command
{
    protected $signature = 'psgc:sync {--source= : A web address or a folder holding regions.json, provinces.json, cities-municipalities.json, sub-municipalities.json and barangays.json (default: the PSGC API at psgc.gitlab.io)}';

    protected $description = 'Save the Philippine Standard Geographic Code (regions, provinces, cities and municipalities, barangays) in the database. Adds and updates only; safe to run again.';

    public function handle(PsgcSync $sync): int
    {
        try {
            $stats = $sync->run($this->option('source') ?: null);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $unmapped = $stats['unmapped'];
        unset($stats['unmapped']);

        foreach ($stats as $figure => $count) {
            $this->line("{$figure}: {$count}");
        }

        if ($unmapped !== []) {
            $this->warn(count($unmapped).' cities or municipalities have a province the site has no key for and were left out: '.implode(', ', array_slice($unmapped, 0, 20)).(count($unmapped) > 20 ? ', …' : ''));
        }

        return self::SUCCESS;
    }
}
