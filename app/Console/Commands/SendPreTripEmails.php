<?php

namespace App\Console\Commands;

use App\Services\TripReminderService;
use Illuminate\Console\Command;

class SendPreTripEmails extends Command
{
    protected $signature = 'reservations:pre-trip';

    protected $description = 'Email each confirmed booker the evening before their trip';

    public function handle(TripReminderService $service): int
    {
        $this->info($service->sendPreTrip().' booking(s) told.');

        return self::SUCCESS;
    }
}
