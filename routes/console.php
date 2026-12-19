<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

// Warn before the axe falls, then swing it. Both hourly, the reminder first so a hold is
// never released in the same pass that would have warned about it.
Schedule::command('reservations:remind')->hourly();
Schedule::command('reservations:expire')->hourly();

Schedule::command('departures:complete')->daily();

// The evening before a departure, in the Philippines: many trips leave before dawn, so this is the
// last time the email is still useful. Manila's clock, not the server's UTC.
Schedule::command('reservations:pre-trip')->dailyAt('17:00')->timezone('Asia/Manila');

// The morning after a trip's last day, once the daily completion has run (08:00 in Manila) and the review
// box is open: late enough to find the joiner at their phone, early enough that the trip is still fresh.
// A departure that completion has not reached yet is left for the next day's run, up to three days on.
Schedule::command('reservations:after-trip')->dailyAt('10:00')->timezone('Asia/Manila');

// New dates for what joiners saved or follow, in the morning in the Philippines. Once a day at most for each.
Schedule::command('wishlist:alerts')->dailyAt('09:00')->timezone('Asia/Manila');

// Livewire's own copy of every upload, photo IDs among them, is removed only when someone else's upload finishes.
Schedule::command('uploads:purge')->hourly();

// Monthly, so next year's holidays appear on their own once the proclamations are
// published, and a late correction upstream is picked up without anyone remembering to run it.
Schedule::command('holidays:import')->monthlyOn(1, '03:00');
