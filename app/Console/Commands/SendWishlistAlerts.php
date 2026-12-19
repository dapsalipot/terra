<?php

namespace App\Console\Commands;

use App\Services\WishlistService;
use Illuminate\Console\Command;

class SendWishlistAlerts extends Command
{
    protected $signature = 'wishlist:alerts';

    protected $description = 'Email each joiner the new dates for their wishlist, once a day at most';

    public function handle(WishlistService $service): int
    {
        $this->info($service->sendAlerts().' email(s) sent.');

        return self::SUCCESS;
    }
}
