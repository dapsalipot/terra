<?php

namespace App\Console\Commands;

use App\Services\ReservationService;
use Illuminate\Console\Command;

class RemindExpiringHolds extends Command
{
    protected $signature = 'reservations:remind {--hours=3 : How close to expiry to warn} {--proof-hours=12 : How close to the proof-of-payment deadline to warn}';

    protected $description = 'Email joiners, and their hosts, about a request that is about to lapse, and joiners about proof of payment that is due';

    public function handle(ReservationService $service): int
    {
        $count = $service->remindExpiringHolds((int) $this->option('hours'), (int) $this->option('proof-hours'));

        $this->info($count.' hold(s) warned.');

        return self::SUCCESS;
    }
}
