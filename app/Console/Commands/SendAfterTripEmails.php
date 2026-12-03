<?php

namespace App\Console\Commands;

use App\Services\TripReminderService;
use Illuminate\Console\Command;

class SendAfterTripEmails extends Command
{
    protected $signature = 'reservations:after-trip';

    protected $description = 'Email each confirmed booker the morning after their trip ends';

    public function handle(TripReminderService $service): int
    {
        $this->info($service->sendAfterTrip().' booking(s) told.');

        return self::SUCCESS;
    }
}
