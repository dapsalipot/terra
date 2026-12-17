<?php

namespace App\Console\Commands;

use App\Models\PremiumVoucher;
use Illuminate\Console\Command;

class MakeVouchers extends Command
{
    protected $signature = 'vouchers:make
        {type : host (or organizer) or joiner: the only kind of account that can claim it}
        {count=1 : How many links, from 1 to 50}';

    protected $description = 'Make voucher links and print them as sign-up links, one per line, ready to paste.';

    public function handle(): int
    {
        $side = ['host' => 'host', 'organizer' => 'host', 'joiner' => 'joiner'][$this->argument('type')] ?? null;
        $count = filter_var($this->argument('count'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);

        if ($side === null || $count === false) {
            $this->error('Usage: vouchers:make {host|organizer|joiner} {count from 1 to 50}');

            return self::FAILURE;
        }

        // Only the links, so the whole output can be copied as it is. The note tells the batches apart in the admin's list.
        for ($i = 0; $i < $count; $i++) {
            $this->line(PremiumVoucher::mint("{$side} sign-up", null, $side)->url());
        }

        return self::SUCCESS;
    }
}
