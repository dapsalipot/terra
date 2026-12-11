<?php

namespace App\Services;

use App\Exceptions\AlreadyBookedException;
use App\Exceptions\HostCannotJoinException;
use App\Exceptions\TripOnHoldException;
use App\Mail\MagicLinkMail;
use App\Models\EmergencyContact;
use App\Models\Reservation;
use App\Models\TripDeparture;
use App\Models\TripMeetup;
use App\Models\User;
use App\Support\AccountOutcome;
use App\Support\PhoneNumber;
use App\Support\RegistrationResult;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class RegistrationService
{
    public function __construct(
        private ReservationService $reservations,
        private MagicLinkService $magicLinks,
        private BookingNotifier $notifier = new BookingNotifier,
    ) {}

    /**
     * Book seats and record who is travelling.
     *
     * The booker and the travellers are separate: the booker always supplies contact details
     * and may or may not occupy a seat.
     *
     * @param  array{party_size:int, contact:array, booker_is_traveling:bool, participants:array, create_account:bool, actor:?User}  $data
     */
    public function register(TripDeparture $departure, array $data): RegistrationResult
    {
        $actor = $data['actor'] ?? null;

        if ($actor?->isHost()) {
            throw new HostCannotJoinException;
        }

        // The join page turns the public away, but a form that was already open still posts here.
        if ($departure->trip->isOnHold()) {
            throw new TripOnHoldException;
        }

        $result = DB::transaction(function () use ($departure, $data, $actor) {
            if ($actor) {
                // One live booking per signed-in joiner. Of two submits sent together, the second
                // waits at this lock until the first has committed, then finds its booking. The lock
                // must come before any plain read: MySQL fixes the transaction's view at the first
                // one, and neither this look nor reserve()'s seat count would see what was committed
                // during the wait. And it comes before seats are counted, so whoever took the last
                // seat hears about their booking, not that the trip is full.
                TripDeparture::whereKey($departure->getKey())->lockForUpdate()->firstOrFail();

                if ($held = $departure->liveBookingFor($actor)) {
                    throw new AlreadyBookedException($held);
                }
            }

            // Seats first: reserve() holds a row lock on the departure and is the only thing
            // preventing an oversell. Nesting transactions is safe — Laravel uses savepoints.
            $reservation = $this->reservations->reserve($departure, [
                'party_size' => $data['party_size'],
                'source' => 'app',
            ]);

            $contact = $data['contact'];

            $reservation->update([
                'contact_first_name' => $contact['first_name'] ?? null,
                'contact_middle_name' => $contact['middle_name'] ?? null,
                'contact_last_name' => $contact['last_name'] ?? null,
                'contact_email' => $contact['email'] ?? null,
                'contact_phone' => $contact['phone'] ?? null,
                'pickup_id' => $this->pointOf($departure, 'pickup', $data['pickup_id'] ?? null),
                'dropoff_id' => $this->pointOf($departure, 'dropoff', $data['dropoff_id'] ?? null),
            ]);

            $this->writeParticipants($reservation, $data);

            [$outcome, $magicUrl] = $this->resolveAccount($reservation, $data, $actor);

            // A trip that confirms its own bookings grants the seat here, in the same transaction that took it, so nobody ever
            // sees (or is mailed about) a request that was never going to be asked of anyone.
            if ($departure->trip->auto_confirm) {
                $this->reservations->autoConfirm($reservation);
            }

            return new RegistrationResult($reservation->fresh(['participants']), $outcome, $magicUrl);
        });

        // Once the booking is written, not inside the transaction: a booking that rolled back must not
        // have told anyone, and a slow mail server must not hold the departure's row lock while other
        // people try to book. Only here, not in reserve(), so a walk-in the host adds sends nothing.
        $this->notifier->send($result->reservation, $result->reservation->status === 'confirmed' ? 'booked' : 'received');
        $this->notifier->notifyHostOfRequest($result->reservation);

        return $result;
    }

    /** The id of this trip's point of that kind, or null: a point of another trip, or of the other kind, is never stored. */
    private function pointOf(TripDeparture $departure, string $kind, mixed $id): ?int
    {
        return filled($id)
            ? TripMeetup::where('trip_id', $departure->trip_id)->where('kind', $kind)->whereKey((int) $id)->value('id')
            : null;
    }

    /**
     * Exactly party_size rows, blanks included, so the host can see who is still missing.
     */
    private function writeParticipants(Reservation $reservation, array $data): void
    {
        for ($i = 0; $i < $data['party_size']; $i++) {
            $row = $data['participants'][$i] ?? [];

            $reservation->participants()->create([
                'position' => $i,
                'is_booker' => $i === 0 && ($data['booker_is_traveling'] ?? false),
                'first_name' => $row['first_name'] ?? null,
                'middle_name' => $row['middle_name'] ?? null,
                'last_name' => $row['last_name'] ?? null,
                'birthday' => $row['birthday'] ?? null,
                'gender' => $row['gender'] ?? null,
                'email' => $row['email'] ?? null,
                'phone' => $row['phone'] ?? null,
                'emergency_contact_name' => $row['emergency_contact_name'] ?? null,
                'emergency_contact_phone' => $row['emergency_contact_phone'] ?? null,
                // Already stored by the caller; only the path travels this far.
                'id_image' => $row['id_image'] ?? null,
                'id_uploaded_at' => $row['id_uploaded_at'] ?? null,
            ]);
        }
    }

    /** @return array{0: AccountOutcome, 1: ?string} */
    private function resolveAccount(Reservation $reservation, array $data, ?User $actor): array
    {
        if ($actor) {
            $reservation->update(['joiner_id' => $actor->id]);
            $this->backfillProfile($actor, $data);

            return [AccountOutcome::AlreadySignedIn, null];
        }

        if (! ($data['create_account'] ?? false)) {
            return [AccountOutcome::Guest, null];
        }

        $contact = $data['contact'];
        $existing = User::where('email', $contact['email'])->first();

        if ($existing) {
            return $this->emailTaken($existing, $reservation);
        }

        // The account is always the booker — they supplied the email and will pay.
        try {
            $user = User::create([
                'name' => trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? '')),
                'first_name' => $contact['first_name'] ?? null,
                'middle_name' => $contact['middle_name'] ?? null,
                'last_name' => $contact['last_name'] ?? null,
                'email' => $contact['email'],
                'phone' => $contact['phone'] ?? null,
                'password' => null,
                'role' => 'joiner',
            ]);
        } catch (QueryException $e) {
            // Lost a race: between the check above and this insert, someone claimed the address.
            // A double-tapped submit button is enough to get here, and letting it through would
            // roll back the whole registration and show a 500 over a recoverable situation.
            // Re-query rather than trust the exception's shape, which differs by driver — if the
            // address is still free, this was some other failure and must not be swallowed.
            $raced = User::where('email', $contact['email'])->first();

            if (! $raced) {
                throw $e;
            }

            return $this->emailTaken($raced, $reservation);
        }

        $this->backfillProfile($user, $data);
        $reservation->update(['joiner_id' => $user->id]);

        ['url' => $url] = $this->magicLinks->issue('login', [
            'user_id' => $user->id,
            'email' => $user->email,
            'reservation_id' => $reservation->id,
        ]);

        $this->mailLink($user->email, $url, $user->full_name);

        return [AccountOutcome::AccountCreated, $url];
    }

    /**
     * The address already belongs to an account, so the booking stays a guest booking.
     *
     * Never auto-attach: that would let anyone create a booking that shows up inside a
     * stranger's account. The real owner has to click a link we send to their address.
     *
     * @return array{0: AccountOutcome, 1: ?string}
     */
    private function emailTaken(User $owner, Reservation $reservation): array
    {
        ['url' => $url] = $this->magicLinks->issue('attach', [
            'user_id' => $owner->id,
            'email' => $owner->email,
            'reservation_id' => $reservation->id,
        ]);

        $this->mailLink($owner->email, $url, $owner->full_name);

        return [AccountOutcome::EmailTaken, $url];
    }

    /**
     * Send a magic link once the booking is saved, without ever letting a mail failure cost someone it.
     *
     * Called from inside register()'s transaction, so the send waits for the commit: a booking that
     * rolls back must not have told anyone, and a slow mail server must not hold the departure's row
     * lock while other people try to book. A transport exception — a wrong SMTP host, a dead relay,
     * a throttled provider — is caught and reported. The confirmation screen always shows a copyable
     * link to the booking, so a failed send degrades the experience rather than destroying the record.
     */
    private function mailLink(string $to, string $url, string $name): void
    {
        DB::afterCommit(function () use ($to, $url, $name) {
            try {
                Mail::to($to)->send(new MagicLinkMail($url, $name));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Fill blank profile fields so the next booking pre-fills.
     *
     * Only blanks — a value the user already set is theirs, and a form submission must never
     * silently overwrite it.
     */
    private function backfillProfile(User $user, array $data): void
    {
        // Birthday and gender belong to a traveller, so take them from the booker's own seat
        // if they have one. A booker who is not travelling supplies neither.
        $ownSeat = ($data['booker_is_traveling'] ?? false) ? ($data['participants'][0] ?? []) : [];

        $candidates = [
            'first_name' => $data['contact']['first_name'] ?? null,
            'middle_name' => $data['contact']['middle_name'] ?? null,
            'last_name' => $data['contact']['last_name'] ?? null,
            'phone' => $data['contact']['phone'] ?? null,
            'birthday' => $ownSeat['birthday'] ?? null,
            'gender' => $ownSeat['gender'] ?? null,
        ];

        $fill = collect($candidates)
            ->filter(fn ($value, $key) => filled($value) && blank($user->{$key}))
            ->all();

        if ($fill !== []) {
            $user->update($fill);
        }

        // A first booking leaves the account with someone to pick next time. Only when none is saved: a list
        // the joiner keeps is theirs, and a booking must not add to it behind their back.
        $name = trim($ownSeat['emergency_contact_name'] ?? '');
        $number = PhoneNumber::normalise($ownSeat['emergency_contact_phone'] ?? '');

        if ($name !== '' && $number !== '' && ! EmergencyContact::where('user_id', $user->id)->exists()) {
            EmergencyContact::create(['user_id' => $user->id, 'name' => $name, 'phone' => $number]);
        }
    }
}
