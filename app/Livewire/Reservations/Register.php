<?php

namespace App\Livewire\Reservations;

use App\Exceptions\AlreadyBookedException;
use App\Exceptions\TripFullException;
use App\Exceptions\TripOnHoldException;
use App\Models\EmergencyContact;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Rules\PhMobile;
use App\Services\RegistrationService;
use App\Services\WaitlistService;
use App\Support\PageMeta;
use App\Support\PhoneNumber;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Register extends Component
{
    use WithFileUploads;

    public Trip $trip;

    public TripDeparture $departure;

    /**
     * Seats. Deliberately untyped.
     *
     * A `public int` cannot hold the empty string Livewire sends when someone clears the number
     * field to retype it. PHP leaves the typed property uninitialized, then routes the next read
     * to __get(), where Livewire throws PropertyNotFoundException — a 500 for the ordinary act of
     * backspacing over a number.
     */
    public $partySize = 1;

    public array $contact = [
        'first_name' => '', 'middle_name' => '', 'last_name' => '', 'email' => '', 'phone' => '',
    ];

    public bool $bookerIsTraveling = true;

    public array $participants = [];

    /**
     * A photo ID per seat, keyed by seat index, staged until the booking is written.
     *
     * Separate from $participants because a Livewire temporary upload is an object, and mixing
     * one into the array that gets normalised and serialised straight into the database is how
     * you end up storing a file handle in a name column.
     */
    public array $ids = [];

    /**
     * Names this form until it books, so the same form confirmed twice books once.
     *
     * Back from the booking page puts the form up as it was left, review sheet open and Confirm live, and that copy of
     * the page knows nothing of the booking its twin made. A joiner is caught by the live booking they hold. A guest
     * has none to find, since an address is never matched (nobody can probe who has booked), so the form remembers.
     */
    #[Locked]
    public string $attempt = '';

    public ?string $error = null;

    /**
     * The pickup and drop-off the joiner chose, as the ids of the host's points (a radio sends a string, and nothing sends
     * null, so neither is typed). Scalars, not a list: a list of choices would be swapped whole by Livewire's merge.
     */
    public $pickupId = null;

    public $dropoffId = null;

    /** True when this departure can no longer be joined. Renders a dead-end notice, not a form. */
    public bool $closed = false;

    /** Sold out, which is a queue rather than a closure. */
    public bool $soldOut = false;

    public bool $waitlisted = false;

    public string $waitlistName = '';

    public string $waitlistEmail = '';

    public string $waitlistPhone = '';

    public string $closedReason = '';

    public const BLANK_PARTICIPANT = [
        'first_name' => '', 'middle_name' => '', 'last_name' => '',
        'birthday' => '', 'gender' => '', 'email' => '', 'phone' => '',
        'emergency_contact_name' => '', 'emergency_contact_phone' => '',
        'show_contact' => false,
    ];

    /*
     * How many bookings one source may make in a window. A booking holds its seats for a day
     * before anything is paid (ReservationService::$holdHours), so the window is a day too.
     * The window is fixed, not sliding: it opens at a source's first booking. Late holds from
     * one window overlap the next, so almost twice these numbers can be alive at once.
     *
     * Bookings are counted, not seats: a real group is one booking of up to twenty. The address
     * gets more room because a mobile carrier can put many people behind one.
     */
    private const BOOKINGS_PER_EMAIL = 3;

    private const BOOKINGS_PER_ADDRESS = 10;

    private const BOOKING_WINDOW_SECONDS = 86400;

    public function mount(Trip $trip)
    {
        abort_unless($trip->status === 'published', 404);
        abort_if($trip->isHiddenFrom(Auth::user()), 404);

        if (Auth::user()?->isHost()) {
            return $this->redirectRoute('trips.show', ['trip' => $trip], navigate: true);
        }

        $this->trip = $trip;
        $this->attempt = (string) Str::uuid();
        $this->departure = $trip->departures()->firstOrFail();
        $this->participants = [self::BLANK_PARTICIPANT];

        // A trip can be published while its one departure has sailed or been called off. Show a
        // dead end rather than a form that can only fail on submit.
        if ($this->departure->status === 'cancelled') {
            $this->closed = true;
            $this->closedReason = 'This departure has been cancelled.';

            return null;
        }

        // The daily job marks every departure that has ended as completed: it ran, nobody called it off.
        if ($this->departure->status === 'completed' || $this->departure->starts_at->isPast()) {
            $this->closed = true;
            $this->closedReason = 'This trip has already left.';

            return null;
        }

        /*
         * Sold out is not a dead end, it is a queue.
         *
         * An unpaid hold lapses every few hours here, so "no seats" is very often temporary — and
         * a page that simply says no is the one place this app throws away demand it already has.
         */
        if ($this->departure->spotsLeft() < 1) {
            $this->soldOut = true;

            if ($user = Auth::user()) {
                $this->waitlistName = $user->name ?? '';
                $this->waitlistEmail = $user->email ?? '';
                $this->waitlistPhone = $user->phone ?? '';
            }

            return null;
        }

        // Someone already holding a live booking here wants that booking, not a second one.
        if ($existing = $this->existingReservation()) {
            return $this->openBooking($existing);
        }

        if ($user = Auth::user()) {
            [$first, $last] = $this->nameParts($user);
            $firstContact = EmergencyContact::savedBy($user)->first();

            $this->contact = [
                'first_name' => $first,
                'middle_name' => $user->middle_name ?? '',
                'last_name' => $last,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
            ];
            $this->participants[0] = array_merge(self::BLANK_PARTICIPANT, [
                'first_name' => $first,
                'middle_name' => $user->middle_name ?? '',
                'last_name' => $last,
                'birthday' => $user->birthday?->format('Y-m-d') ?? '',
                'gender' => $user->gender ?? '',
                'phone' => '',
                // The first contact they saved: a joiner with one person to call never has to pick.
                'emergency_contact_name' => $firstContact?->name ?? '',
                'emergency_contact_phone' => $firstContact?->phone ?? '',
            ]);
        }

        $this->restoreDraft();

        return null;
    }

    /**
     * First and last name, falling back to splitting the legacy single `name` column.
     *
     * Every account created before structured name parts existed has only `name`, so without
     * this fallback a long-standing member would meet an empty form — worse than the guest
     * experience. A split is a starting point they can correct, not a claim to be right.
     *
     * @return array{0: string, 1: string}
     */
    private function nameParts(User $user): array
    {
        if (filled($user->first_name) || filled($user->last_name)) {
            return [$user->first_name ?? '', $user->last_name ?? ''];
        }

        $parts = preg_split('/\s+/', trim((string) $user->name)) ?: [];

        return [$parts[0] ?? '', count($parts) > 1 ? (string) end($parts) : ''];
    }

    public function getIsSignedInProperty(): bool
    {
        return Auth::check();
    }

    /**
     * A live booking this visitor already holds on this departure.
     *
     * Only identifiable for a signed-in joiner. A guest is deliberately not matched by email:
     * that would let anyone probe whether an address has booked a given trip.
     */
    private function existingReservation(): ?Reservation
    {
        return Auth::check() ? $this->departure->liveBookingFor(Auth::user()) : null;
    }

    private function openBooking(Reservation $booking)
    {
        return $this->redirectRoute('reservations.show', ['token' => $booking->public_token], navigate: true);
    }

    /**
     * The booking this very form made, while it is still live. This session wrote it, so it is the visitor's own to see.
     * A cancelled one is no reason to turn a second try away.
     */
    private function bookingMadeFromThisForm(): ?Reservation
    {
        $token = session('booked.'.$this->attempt);

        return $token ? Reservation::where('public_token', $token)->whereIn('status', Reservation::HOLDING)->first() : null;
    }

    /**
     * The most seats this booking can take.
     *
     * Capped by what is actually left rather than the blanket 20, so the stepper cannot walk
     * someone into a TripFullException they could have been shown up front.
     */
    public function getMaxSeatsProperty(): int
    {
        return max(1, min(20, $this->spotsLeft()));
    }

    /**
     * Photos for the trip panel, best first.
     *
     * `cover_url` is not a plain accessor: when the host has uploaded no cover it returns a stock
     * photo chosen from the place's category. So this cannot be "cover, then the rest" — a host
     * with three real photos and no cover set would lead with a picture of somewhere they have
     * never been. Real images always win; the stock shot appears only when there is nothing else.
     *
     * @return array<int, array{url: string, alt: string}>
     */
    public function getGalleryProperty(): array
    {
        $shot = fn (?string $url) => $url ? ['url' => $url, 'alt' => $this->trip->title] : null;

        $gallery = collect([$this->trip->cover_photo ? $shot($this->trip->cover_url) : null])
            ->concat($this->trip->photos->map(fn ($p) => $shot($p->url)))
            ->filter()
            ->values();

        return $gallery->isNotEmpty()
            ? $gallery->all()
            : array_filter([$shot($this->trip->cover_url)]);
    }

    /**
     * Seats remaining, resolved once per request.
     *
     * updatedPartySize() and render() both want it, and spotsLeft() is a query — without the memo a single
     * tap on the stepper pays for it twice.
     */
    private ?int $spotsLeft = null;

    private function spotsLeft(): int
    {
        return $this->spotsLeft ??= $this->closed ? 0 : $this->departure->spotsLeft();
    }

    /**
     * Seats drive the traveller list: a card for each seat, and the rows past the seat count are always blank.
     *
     * A seat that goes is blanked, not removed, and review() and submit() drop the blank rows. Removing it here
     * would answer the browser with a shorter list than it sent, and Livewire answers that by putting the server's
     * whole list in place of its own, wiping what was typed on the seats that stay while the request was out. A row
     * set to blank is just a new value: resources/js/join-form.js does the same in the browser, so the answer is
     * nothing new. The photo goes with the seat either way, because it belongs to the person who was on it.
     */
    public function updatedPartySize(): void
    {
        // Mid-edit the field is legitimately empty: select-all-and-retype, or backspace before
        // typing "12". Clamping to 1 here would rewrite the box under the user's cursor and make
        // a two-digit number impossible to type. Leave it be; validation catches it on submit.
        if (blank($this->partySize)) {
            return;
        }

        $this->partySize = max(1, min($this->maxSeats, (int) $this->partySize));

        while (count($this->participants) < $this->partySize) {
            $this->participants[] = self::BLANK_PARTICIPANT;
        }

        foreach (array_keys($this->participants) as $i) {
            if ($i >= $this->partySize) {
                $this->participants[$i] = self::BLANK_PARTICIPANT;
            }
        }

        $this->ids = array_filter($this->ids, fn ($seat) => $seat < $this->partySize, ARRAY_FILTER_USE_KEY);
        $this->saveDraft();
    }

    /**
     * One card, and at most one photo, per seat: drops the blank rows past the seat count. A seat that goes takes its
     * photo with it: left behind, the photo would be attached to whoever was given that seat next.
     */
    private function trimToPartySize(): void
    {
        // An empty box is no count to cut to: array_slice() would take every seat, and validation is about to say so.
        if (blank($this->partySize)) {
            return;
        }

        // From the end, so filled earlier seats survive.
        $this->participants = array_slice($this->participants, 0, $this->partySize);
        $this->ids = array_intersect_key($this->ids, $this->participants);
    }

    /**
     * After a "full" refusal, cut the form down to the seats left and say who came off.
     *
     * Cards and seat count have to move together: with more cards than seats, the review sheet
     * listed everyone at the lower price and only the first of them were booked. With no seat left
     * there is nothing to cut to, so the form stays as it was typed.
     */
    private function cutToSeatsLeft(): void
    {
        $left = $this->departure->fresh()->spotsLeft();

        if ($left < 1 || $left >= count($this->participants)) {
            return;
        }

        $removed = array_map(
            fn (array $p) => trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? '')),
            array_slice($this->participants, $left),
        );

        $this->partySize = $left;
        $this->trimToPartySize();
        $this->saveDraft();

        $this->error = 'This departure now has only '.$left.' '.Str::plural('seat', $left).' left, so we took '
            .Arr::join($removed, ', ', ' and ').' off this booking. Nothing is booked yet. Check who is going, then confirm.';
    }

    public function updatedContact(): void
    {
        $this->mirrorBookerSeat();
        $this->saveDraft();
    }

    public function updatedBookerIsTraveling(bool $value): void
    {
        if ($value) {
            // Seat 1 becomes the booker's. If someone else was on it, their birthday, address and photo ID go with
            // them: only the name is copied across, so left behind they would be filed under the booker's name.
            if (! $this->seatMirrorsContact(0)) {
                $this->clearSeat(0);
            }

            $this->mirrorBookerSeat();
            $this->saveDraft();

            return;
        }

        // Clear seat 1 only if it still mirrors the contact block untouched. If the booker typed
        // a different name there it is theirs, and wiping it would destroy their work.
        if ($this->seatMirrorsContact(0)) {
            $this->clearSeat(0);
        }

        $this->saveDraft();
    }

    /** Empty a seat, and send its photo ID with it: the photo belongs to the person who was on the seat. */
    private function clearSeat(int $i): void
    {
        $this->participants[$i] = self::BLANK_PARTICIPANT;
        unset($this->ids[$i]);
    }

    public function toggleContactFor(int $i): void
    {
        $this->participants[$i]['show_contact'] = ! ($this->participants[$i]['show_contact'] ?? false);
    }

    /**
     * Put the booker's own address on someone else's seat.
     *
     * Requiring an email per seat is only reasonable if there is a one-tap answer: a booker
     * organising five friends rarely has five addresses to hand, and without this the rule would
     * be a wall rather than a prompt. Sharing one inbox across seats is a legitimate answer — the
     * booker is the person the host needs to reach.
     */
    public function useBookerEmail(int $i): void
    {
        $this->participants[$i]['email'] = trim((string) ($this->contact['email'] ?? ''));
        $this->saveDraft();
    }

    /**
     * Gender chips toggle rather than latch.
     *
     * It is optional, so a mis-tap has to be undoable. With a plain $set the only way back from
     * an accidental answer was to reload the page and lose the rest of the form.
     */
    public function setGender(int $i, string $value): void
    {
        $this->participants[$i]['gender'] = ($this->participants[$i]['gender'] ?? '') === $value ? '' : $value;
        $this->saveDraft();
    }

    /**
     * Fill a seat from the signed-in person's account, so they pick "me" instead of typing themselves again.
     *
     * Seat -1 is the "Your details" card (contact only). The booker's own seat also takes the contact, since it is
     * the same person. Keys are set one by one: a whole-array swap would wipe what was typed on this seat meanwhile.
     */
    public function useMe(int $i): void
    {
        $user = Auth::user();

        if (! $user || ($i >= 0 && ! isset($this->participants[$i]))) {
            return;
        }

        [$first, $last] = $this->nameParts($user);
        $me = [
            'first_name' => $first, 'middle_name' => $user->middle_name ?? '', 'last_name' => $last,
            'email' => (string) $user->email, 'phone' => (string) ($user->phone ?? ''),
        ];

        $ownsContact = $i < 0 || ($i === 0 && $this->bookerIsTraveling);

        if ($ownsContact) {
            foreach ($me as $field => $value) {
                $this->contact[$field] = $value;
            }
        }

        if ($i >= 0) {
            foreach ($me as $field => $value) {
                // The booker's seat takes its email from the contact; a seat of its own keeps what it is given.
                if (! ($ownsContact && in_array($field, ['email', 'phone'], true))) {
                    $this->participants[$i][$field] = $value;
                }
            }

            $this->participants[$i]['birthday'] = $user->birthday?->format('Y-m-d') ?? '';
            $this->participants[$i]['gender'] = (string) ($user->gender ?? '');
        } elseif ($this->bookerIsTraveling && isset($this->participants[0])) {
            $this->participants[0]['birthday'] = $user->birthday?->format('Y-m-d') ?? '';
            $this->participants[0]['gender'] = (string) ($user->gender ?? '');
        }

        $this->resetValidation();
        $this->saveDraft();
    }

    /** A saved emergency contact on a seat, picked instead of typed. A contact that is not theirs is ignored. */
    public function useEmergencyContact(int $i, int $contactId): void
    {
        $contact = Auth::user() ? EmergencyContact::where('user_id', Auth::id())->find($contactId) : null;

        if (! $contact || ! isset($this->participants[$i])) {
            return;
        }

        $this->participants[$i]['emergency_contact_name'] = $contact->name;
        $this->participants[$i]['emergency_contact_phone'] = $contact->phone;
        $this->resetValidation(["participants.{$i}.emergency_contact_name", "participants.{$i}.emergency_contact_phone"]);
        $this->saveDraft();
    }

    /** Put the emergency contact back to empty boxes, to type someone who is not saved. */
    public function typeEmergencyContact(int $i): void
    {
        if (! isset($this->participants[$i])) {
            return;
        }

        $this->participants[$i]['emergency_contact_name'] = '';
        $this->participants[$i]['emergency_contact_phone'] = '';
        $this->saveDraft();
    }

    /*
     * A registration belongs to an account. A guest is shown a wall in place of the form (the page, not just the
     * buttons, so no photo ID is uploaded to a form that cannot book), and these two take them to sign up or log in
     * and bring them back here: Laravel's own `url.intended`, which password log-in, sign-up and Google all honour.
     * It is set on the tap, not on every visit, so a guest who only looked is not sent here by a later log-in.
     */
    /** The host's points of one kind for this trip, in order. */
    private function pointsOf(string $kind): Collection
    {
        $this->trip->loadMissing('meetups.municipality', 'dropoffs.municipality');

        return $kind === 'pickup' ? $this->trip->meetups : $this->trip->dropoffs;
    }

    /** With exactly one point of a kind there is nothing to choose, so it is the joiner's; with none, nothing is. */
    private function settlePoints(): void
    {
        foreach (['pickup' => 'pickupId', 'dropoff' => 'dropoffId'] as $kind => $field) {
            $points = $this->pointsOf($kind);

            if ($points->count() === 1) {
                $this->{$field} = (string) $points->first()->id;
            } elseif ($points->isEmpty()) {
                $this->{$field} = null;
            }
        }
    }

    public function updatedPickupId(): void
    {
        $this->saveDraft();
    }

    public function updatedDropoffId(): void
    {
        $this->saveDraft();
    }

    public function signUp()
    {
        return $this->sendToAccount('register');
    }

    public function logIn()
    {
        return $this->sendToAccount('login');
    }

    private function sendToAccount(string $route)
    {
        session()->put('url.intended', route('trips.join', $this->trip));
        session()->flash('status', 'Create an account or log in to finish registering for '.$this->trip->title.'.');

        return $this->redirect(route($route), navigate: true);
    }

    /** Copy the booker's name into their own seat; never their birthday or gender. */
    private function mirrorBookerSeat(): void
    {
        if (! $this->bookerIsTraveling || $this->participants === []) {
            return;
        }

        foreach (['first_name', 'middle_name', 'last_name'] as $field) {
            $this->participants[0][$field] = $this->contact[$field] ?? '';
        }
    }

    private function seatMirrorsContact(int $i): bool
    {
        $same = fn (string $f) => strcasecmp(
            trim((string) ($this->participants[$i][$f] ?? '')),
            trim((string) ($this->contact[$f] ?? '')),
        ) === 0;

        return $same('first_name') && $same('middle_name') && $same('last_name');
    }

    public function joinWaitlist(WaitlistService $waitlist): void
    {
        $this->validate([
            'waitlistName' => ['required', 'string', 'max:120'],
            'waitlistEmail' => ['required', 'email', 'max:180'],
            'waitlistPhone' => ['nullable', 'string', 'max:32', new PhMobile],
        ], [
            'waitlistName.required' => 'Tell us your name.',
            'waitlistEmail.required' => 'We need an email to tell you when a seat opens.',
            'waitlistEmail.email' => 'That email address does not look right.',
        ], [
            'waitlistName' => 'name',
            'waitlistEmail' => 'email',
            'waitlistPhone' => 'mobile number',
        ]);

        try {
            $waitlist->join($this->departure, [
                'user_id' => Auth::id(),
                'name' => $this->waitlistName,
                'email' => $this->waitlistEmail,
                'phone' => $this->waitlistPhone ?: null,
                'party_size' => 1,
            ]);
        } catch (TripOnHoldException $e) {
            $this->closed = true;
            $this->closedReason = $e->getMessage();

            return;
        }

        $this->waitlisted = true;
    }

    protected function rules(): array
    {
        $rules = [
            'partySize' => ['required', 'integer', 'min:1', 'max:20'],
            'contact.first_name' => ['required', 'string', 'max:80'],
            'contact.middle_name' => ['nullable', 'string', 'max:80'],
            'contact.last_name' => ['required', 'string', 'max:80'],
            'contact.email' => ['required', 'email', 'max:180'],
            'contact.phone' => ['required', 'string', 'max:32', new PhMobile],
            'participants.*.middle_name' => ['nullable', 'string', 'max:80'],
            'participants.*.birthday' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'participants.*.gender' => ['nullable', 'string', 'max:24'],
            'participants.*.phone' => ['nullable', 'string', 'max:32', new PhMobile],
            // Required, unlike every other per-traveller field. A trip up a mountain with
            // nobody to call is the one gap worth blocking a booking over.
            'participants.*.emergency_contact_name' => ['required', 'string', 'max:120'],
            'participants.*.emergency_contact_phone' => ['required', 'string', 'max:32', new PhMobile],
            'ids.*' => ['nullable', 'image', 'max:5120'],
        ];

        // Required only when there is something to choose between; a lone point is recorded for them (settlePoints).
        foreach (['pickup' => 'pickupId', 'dropoff' => 'dropoffId'] as $kind => $field) {
            $rules[$field] = [
                $this->pointsOf($kind)->count() > 1 ? 'required' : 'nullable',
                Rule::exists('trip_meetups', 'id')->where('trip_id', $this->trip->id)->where('kind', $kind),
            ];
        }

        /*
         * Names are required per seat, not by wildcard, because seat 1 is a special case.
         *
         * While the booker is travelling, seat 1 mirrors the contact block — the same box, shown
         * once. Requiring it here too would raise two errors for one empty field and send the
         * booker hunting for a second thing to fill in. The contact rules above already cover the
         * name and the email; submit() re-mirrors the name before validating so the copy is never
         * stale, and normalisedParticipants() fills that seat's email from the contact.
         */
        foreach (array_keys($this->participants) as $i) {
            $presence = $this->bookerIsTraveling && $i === 0 ? 'nullable' : 'required';

            $rules["participants.{$i}.first_name"] = [$presence, 'string', 'max:80'];
            $rules["participants.{$i}.last_name"] = [$presence, 'string', 'max:80'];
            $rules["participants.{$i}.email"] = [$presence, 'email', 'max:180'];

            /*
             * The whole point of the host's toggle.
             *
             * Without this rule the requirement was decoration: a joiner booked, was never asked,
             * and the host found out at the permit desk. Required per seat rather than by
             * wildcard so the message names the traveller it is missing for.
             */
            if ($this->trip->requires_id) {
                $rules["ids.{$i}"] = ['required', 'image', 'max:5120'];
            }
        }

        return $rules;
    }

    /**
     * Field names in plain words, so no message ever shows a path like "participants.0.emergency_contact_name".
     * Every message is also written out in messages(): this is the net under any rule that has none.
     */
    protected function validationAttributes(): array
    {
        $names = [
            'partySize' => 'number of seats',
            'pickupId' => 'pickup point',
            'dropoffId' => 'drop-off point',
            'contact.first_name' => 'first name',
            'contact.middle_name' => 'middle name',
            'contact.last_name' => 'last name',
            'contact.email' => 'email',
            'contact.phone' => 'mobile number',
        ];

        foreach (array_keys($this->participants) as $i) {
            $seat = $this->seatLabel($i);

            foreach ([
                'first_name' => 'first name', 'middle_name' => 'middle name', 'last_name' => 'last name',
                'email' => 'email', 'phone' => 'mobile number', 'birthday' => 'birthday', 'gender' => 'gender',
                'emergency_contact_name' => 'emergency contact name',
                'emergency_contact_phone' => 'emergency contact number',
            ] as $field => $label) {
                $names["participants.{$i}.{$field}"] = $label.($seat === '' ? '' : ' for '.$seat);
            }

            $names["ids.{$i}"] = 'photo ID'.($seat === '' ? '' : ' for '.$seat);
        }

        return $names;
    }

    /** "" when there is one traveller, else "seat 2": a message only says which seat when there is a choice. */
    private function seatLabel(int $i): string
    {
        return count($this->participants) > 1 || ! $this->bookerIsTraveling ? 'seat '.($i + 1) : '';
    }

    /**
     * Custom messages.
     *
     * Named `messages()`, not `validationMessages()`. Livewire reads only the former
     * (HandlesValidation::getMessages) even though it accepts either name for attributes, so
     * everything in here was silently inert until the seat messages needed to reach the screen.
     *
     * Each message sits under its own field, so it says what to do there, not which field it is.
     */
    protected function messages(): array
    {
        $messages = [
            'partySize.required' => 'Enter how many seats.',
            'partySize.integer' => 'Enter a whole number of seats.',
            'partySize.min' => 'Book at least one seat.',
            'partySize.max' => 'You can book up to 20 seats at a time.',
            'contact.first_name.required' => 'We need your first name.',
            'contact.last_name.required' => 'We need your last name.',
            'contact.email.required' => 'We need an email. Your booking link goes there.',
            'contact.email.email' => 'That email address does not look right.',
            'contact.phone.required' => 'We need a mobile number so the host can reach you.',
            'pickupId.required' => 'Choose where you will join the trip.',
            'pickupId.exists' => 'Choose one of the pickup points listed.',
            'dropoffId.required' => 'Choose where you will get off.',
            'dropoffId.exists' => 'Choose one of the drop-off points listed.',
        ];

        foreach (array_keys($this->participants) as $i) {
            $who = $this->seatLabel($i) === '' ? '' : ' for seat '.($i + 1);

            $messages["participants.{$i}.first_name.required"] = 'Add a first name'.$who.'.';
            $messages["participants.{$i}.last_name.required"] = 'Add a last name'.$who.'.';
            $messages["participants.{$i}.email.required"] = 'Add an email address'.$who.'.';
            $messages["participants.{$i}.email.email"] = 'That email address does not look right.';
            $messages["participants.{$i}.birthday.date"] = 'Enter a real date.';
            $messages["participants.{$i}.birthday.before"] = 'A birthday has to be in the past.';
            $messages["participants.{$i}.birthday.after"] = 'That birthday looks like a typo. Check the year.';
            $messages["participants.{$i}.emergency_contact_name.required"] = 'Add someone we can call in an emergency'.$who.'.';
            $messages["participants.{$i}.emergency_contact_phone.required"] = 'Add their mobile number'.$who.'.';
            $messages["ids.{$i}.required"] = 'Add a photo of the ID'.$who.'.';
            $messages["ids.{$i}.image"] = 'That file is not a photo. Use a JPG or PNG.';
            $messages["ids.{$i}.max"] = 'That photo is over 5 MB. Choose a smaller one.';
        }

        return $messages;
    }

    /** Set once the form has passed validation and the review sheet is on screen. */
    public bool $showReview = false;

    /**
     * Check everything, then show what is about to be booked.
     *
     * Validation runs here rather than on the final button so the review sheet can never open
     * over a form that is going to be rejected — being shown a tidy summary and *then* told a
     * seat is missing an email is worse than never seeing the summary at all.
     */
    public function review()
    {
        // The page shows a guest no form, so this is only a request made by hand.
        if (! $this->isSignedIn) {
            return $this->signUp();
        }

        if ($this->closed) {
            return null;
        }

        $this->error = null;
        $this->trimToPartySize();
        $this->mirrorBookerSeat();
        $this->settlePoints();
        $this->validateOrFocus();

        $this->showReview = true;

        return null;
    }

    /**
     * Validate; when something is wrong, tell the page to bring the first marked field into view.
     * With no summary at the top the message sits on its field, which on a long booking can be off screen.
     */
    private function validateOrFocus(): void
    {
        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('focus-first-error');

            throw $e;
        }
    }

    public function closeReview(): void
    {
        $this->showReview = false;
    }

    public function submit(RegistrationService $service)
    {
        // Nothing is counted, stored or booked for a guest, however the request came.
        if (! $this->isSignedIn) {
            return $this->signUp();
        }

        if ($this->closed) {
            return null;
        }

        // Booked from another tab since this page opened, or from this form before Back brought it up again. Asked
        // first, so nothing is counted and no ID photo is stored. register() asks again under a lock, for submits
        // that arrive together.
        if ($existing = $this->existingReservation() ?? $this->bookingMadeFromThisForm()) {
            return $this->openBooking($existing);
        }

        // Seat 1 is exempt from the name rules while it mirrors the contact block, so the mirror
        // has to be current before those rules are skipped. wire:model.blur means the last field
        // touched may not have synced when the button was clicked.
        $this->trimToPartySize();
        $this->mirrorBookerSeat();
        $this->settlePoints();

        $this->error = null;
        $this->validateOrFocus();

        // After validation, so a typo costs nothing. Before any ID photo is saved.
        if (! $this->claimBooking()) {
            return null;
        }

        $participants = $this->normalisedParticipants();
        $result = null;

        try {
            // Only the rows register() will write: after a "full" refusal lowers the seat count,
            // the form still holds more travellers than that. Each path goes into $participants as
            // its photo is saved, so the clean-up below knows of it even if a later one fails.
            for ($seat = 0; $seat < (int) $this->partySize; $seat++) {
                if (isset($participants[$seat], $this->ids[$seat])) {
                    // Private disk, like every other identity document here.
                    $participants[$seat]['id_image'] = $this->ids[$seat]->store('ids', 'local');
                    $participants[$seat]['id_uploaded_at'] = now();
                }
            }

            $result = $service->register($this->departure, [
                'party_size' => (int) $this->partySize,
                'contact' => $this->normalisedContact(),
                'booker_is_traveling' => $this->bookerIsTraveling,
                'participants' => $participants,
                'pickup_id' => $this->pickupId,
                'dropoff_id' => $this->dropoffId,
                'actor' => Auth::user(),
            ]);
        } catch (AlreadyBookedException $e) {
            $this->releaseBooking();

            return $this->openBooking($e->reservation);
        } catch (TripFullException $e) {
            // No seats were held, so this is not one of the visitor's bookings.
            $this->releaseBooking();
            $this->error = $e->getMessage();
            $this->cutToSeatsLeft();

            return null;
        } catch (TripOnHoldException $e) {
            // The host's payment details went away while the form was open: nothing was held, and nothing can be.
            $this->releaseBooking();
            $this->closed = true;
            $this->closedReason = $e->getMessage();

            return null;
        } finally {
            // A rollback undoes rows, not files. With no booking, however that came about, its
            // photos go. The form still holds the uploads, so another try saves them again.
            // ponytail: a request killed outright never gets here. If that shows up, sweep ids/ for files no traveller points to.
            if ($result === null) {
                Storage::disk('local')->delete(array_filter(array_column($participants, 'id_image')));
            }
        }

        session()->forget($this->draftKey());
        session()->put('booked.'.$this->attempt, $result->reservation->public_token);

        // What happened, never the sign-in link: when the address already had an account, the link signs in to it.
        session()->flash('registration_outcome', $result->outcome->value);

        return $this->openBooking($result->reservation);
    }

    /** @return array<string, int> limiter key => bookings it allows in a window */
    private function bookingLimits(): array
    {
        return [
            // ponytail: the exact address, so an IPv6 client can move around its /64. Group by /64 if that shows up.
            'booking:ip:'.request()->ip() => self::BOOKINGS_PER_ADDRESS,
            // Lowercased as it is stored. Hashed so that no email address sits in a cache key.
            'booking:email:'.sha1(strtolower(trim($this->contact['email']))) => self::BOOKINGS_PER_EMAIL,
        ];
    }

    /**
     * Take one booking from the allowance of this address and this email, or refuse.
     *
     * Counted first and compared after: reading the count, booking and then counting would let a
     * burst of requests sent together all find room. A refused attempt is handed straight back.
     */
    private function claimBooking(): bool
    {
        $wait = null;

        foreach ($this->bookingLimits() as $key => $allowed) {
            if (RateLimiter::hit($key, self::BOOKING_WINDOW_SECONDS) > $allowed) {
                $wait = max($wait ?? 0, RateLimiter::availableIn($key));
            }
        }

        if ($wait === null) {
            return true;
        }

        $this->releaseBooking();

        // Rounded up, so nobody is told to come back too early. The wording does not say which
        // limit it was, so it does not report on what else an email address has been booking.
        $hours = max(1, (int) ceil($wait / 3600));
        $this->error = 'Nothing was booked: there have been too many new bookings from this email or connection. '
            .'Your details are still filled in. Try again in '.$hours.' '.Str::plural('hour', $hours).'.';

        return false;
    }

    private function releaseBooking(): void
    {
        foreach (array_keys($this->bookingLimits()) as $key) {
            RateLimiter::decrement($key, self::BOOKING_WINDOW_SECONDS);
        }
    }

    private function normalisedContact(): array
    {
        return [
            'first_name' => trim($this->contact['first_name']),
            'middle_name' => trim($this->contact['middle_name']) ?: null,
            'last_name' => trim($this->contact['last_name']),
            'email' => strtolower(trim($this->contact['email'])),
            'phone' => PhoneNumber::normalise($this->contact['phone']),
        ];
    }

    private function normalisedParticipants(): array
    {
        return collect($this->participants)->map(function (array $p, int $i) {
            $email = strtolower(trim($p['email'] ?? '')) ?: null;

            /*
             * The booker's own seat inherits their contact address.
             *
             * It is the only seat exempt from the email rule, because asking for it there would
             * be a second box for an address already given a section earlier. Filling it here
             * keeps the roster complete without the duplicate question — and only when blank, so
             * a booker who deliberately gave their seat a different address keeps it.
             */
            if ($email === null && $this->bookerIsTraveling && $i === 0) {
                $email = strtolower(trim($this->contact['email'] ?? '')) ?: null;
            }

            return [
                'first_name' => trim($p['first_name'] ?? '') ?: null,
                'middle_name' => trim($p['middle_name'] ?? '') ?: null,
                'last_name' => trim($p['last_name'] ?? '') ?: null,
                'birthday' => ($p['birthday'] ?? '') ?: null,
                'gender' => ($p['gender'] ?? '') ?: null,
                'email' => $email,
                'phone' => ($p['phone'] ?? '') ? PhoneNumber::normalise($p['phone']) : null,
                'emergency_contact_name' => trim($p['emergency_contact_name'] ?? '') ?: null,
                'emergency_contact_phone' => ($p['emergency_contact_phone'] ?? '')
                    ? PhoneNumber::normalise($p['emergency_contact_phone'])
                    : null,
            ];
        })->all();
    }

    private function draftKey(): string
    {
        return 'reg-draft.'.$this->departure->id;
    }

    /** Session-only, so a refresh or a stray back-navigation does not wipe a filled form. */
    private function saveDraft(): void
    {
        session()->put($this->draftKey(), [
            'partySize' => $this->partySize,
            'contact' => $this->contact,
            'bookerIsTraveling' => $this->bookerIsTraveling,
            'participants' => $this->participants,
            'pickupId' => $this->pickupId,
            'dropoffId' => $this->dropoffId,
        ]);
    }

    private function restoreDraft(): void
    {
        $draft = session($this->draftKey());

        if (! is_array($draft)) {
            return;
        }

        $this->partySize = $draft['partySize'] ?? $this->partySize;
        $this->contact = array_merge($this->contact, $draft['contact'] ?? []);
        $this->bookerIsTraveling = $draft['bookerIsTraveling'] ?? $this->bookerIsTraveling;

        // A point the host has removed since is dropped, not kept as a choice nobody can see.
        $this->pickupId = $this->pointsOf('pickup')->contains('id', (int) ($draft['pickupId'] ?? 0)) ? (string) $draft['pickupId'] : null;
        $this->dropoffId = $this->pointsOf('dropoff')->contains('id', (int) ($draft['dropoffId'] ?? 0)) ? (string) $draft['dropoffId'] : null;
        $this->participants = collect($draft['participants'] ?? $this->participants)
            ->map(fn ($p) => array_merge(self::BLANK_PARTICIPANT, is_array($p) ? $p : []))
            ->all();
    }

    public function render()
    {
        // Seats can be blank while the field is being retyped, so the totals fall back to one
        // rather than rendering a price of zero.
        $seats = max(1, (int) $this->partySize);

        return view('livewire.reservations.register', [
            'gallery' => $this->gallery,
            'spotsLeft' => $this->spotsLeft(),
            'maxSeats' => $this->maxSeats,
            'seats' => $seats,
            'perSeat' => $this->trip->current_price,
            'total' => $this->trip->current_price * $seats,
            'payableNow' => $this->trip->payable_now * $seats,
            'savedContacts' => EmergencyContact::savedBy(Auth::user()),
        ])->layout('components.layouts.site', ['tabbar' => false, 'meta' => PageMeta::join($this->trip)]);
    }
}
