<?php

use App\Mail\BookingMail;
use App\Mail\HostRequestMail;
use App\Services\BookingNotifier;
use Illuminate\Support\Facades\Mail;

/*
 * An admin moves a whole booking to another date of its trip. The joiner and the host are each told, in an email of its own;
 * the rules of the move itself are further down.
 */

it('writes the joiner the old date, the new date and the reason', function () {
    $booking = journeyBooking(['status' => 'confirmed']);
    $html = (new BookingMail($booking, 'moved', 'Host asked to shift it', 0, 'Sat, 3 Jan 2027'))->render();

    expect($html)->toContain('Sat, 3 Jan 2027')
        ->toContain($booking->departure->starts_at->format('D, j M Y'))
        ->toContain('Host asked to shift it');
});

it('writes the moved email with no reason and no old date, as the preview does', function () {
    $mail = new BookingMail(journeyBooking(), 'moved');
    $html = $mail->render();

    expect($html)->toBeString()->not->toBeEmpty()->not->toContain('It was on')
        ->and($mail->subject)->toContain('moved to a new date');
});

it('writes the host the same news with a way to the roster', function () {
    $booking = journeyBooking(['status' => 'confirmed']);
    $html = (new HostRequestMail($booking, 'moved', 'Sat, 3 Jan 2027', 'Host asked to shift it'))->render();

    expect($html)->toContain('Maria Santos')
        ->toContain('Sat, 3 Jan 2027')
        ->toContain('Host asked to shift it')
        ->toContain(route('host.roster', $booking->departure));
});

it('mails the joiner only where there is an address, and always the host', function () {
    Mail::fake();
    $booking = journeyBooking(['status' => 'confirmed', 'contact_email' => null, 'guest_name' => 'Walk In']);
    $notifier = new BookingNotifier;

    $notifier->send($booking, 'moved', null, 0, 'Sat, 3 Jan 2027');
    Mail::assertNothingSent();

    $notifier->notifyHostOfMove($booking, 'Sat, 3 Jan 2027', null);
    Mail::assertSent(HostRequestMail::class, fn ($mail) => $mail->hasTo('ridgeline@example.com') && $mail->kind === 'moved');
});
