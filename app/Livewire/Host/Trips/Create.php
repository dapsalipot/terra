<?php

namespace App\Livewire\Host\Trips;

use App\Models\HostMeetupPreset;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDestination;
use App\Models\TripDraft;
use App\Models\TripMeetup;
use App\Services\PlaceService;
use App\Services\ReservationService;
use App\Services\TripReminderService;
use App\Services\WaitlistService;
use App\Support\HikeGrades;
use App\Support\HostPlaceLimit;
use App\Support\PackingItems;
use App\Support\PaymentDetails;
use App\Support\PaymentTerms;
use App\Support\Provinces;
use App\Support\TrailFeatures;
use App\Support\Visibility;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Create extends Component
{
    use WithFileUploads;

    /** 1 Where & the trail · 2 The trip · 3 What's included · 4 Logistics · 5 Pricing · 6 Publish */
    public const LAST_STEP = 6;

    public int $step = 1;

    // Step 1 — the trip
    /** @var array<int, array{place_id:int, days:list<string>, day_notes:list<string>}> — one short line and one free-text note per day */
    public array $destinations = [];

    public string $title = '';

    public string $description = '';

    /** @var array<int, array{label:string, note:string, image:mixed}> */
    public array $inclusions = [
        ['label' => 'Transport', 'note' => '', 'image' => null],
        ['label' => 'Permits', 'note' => '', 'image' => null],
        ['label' => 'Guide', 'note' => '', 'image' => null],
    ];

    /**
     * What joiners should bring, as keys from App\Support\PackingItems.
     *
     * Allow-listed rather than free text for the same reason trail features are: one vocabulary
     * across every trip, so "headlamp" is never also "head lamp" and "flashlight".
     *
     * @var array<int, string>
     */
    public array $packing = [];

    /** Ask every traveller for a photo of their ID. Off unless the host turns it on. */
    public bool $requiresId = false;

    public $cover = null;

    /** @var array uploaded carousel photos */
    public array $photos = [];

    /**
     * Trail detail, one entry per hiking destination, keyed by place id.
     *
     * Keyed by place rather than by position so reordering or removing a stop can never
     * shift one mountain's numbers onto another.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $hikes = [];

    /**
     * `municipality_id` is the town the jump-off line is in. `province` is only there to pick it from, as on a pickup:
     * it is never saved, and neither key counts as something the host filled in (trailFilledCount, applyTo).
     */
    public const BLANK_HIKE = [
        'trail_name' => '', 'jump_off' => '', 'province' => '', 'municipality_id' => '', 'masl' => '', 'elevation_gain_m' => '',
        'distance_km' => '', 'duration_hours' => '', 'difficulty' => '', 'trail_class' => '',
        'trail_type' => '', 'features' => [], 'pulag_factors' => [],
    ];

    // Step 2 — logistics
    /**
     * The saved pickup points this trip uses, each a copy of the point with this trip's own time. A host chooses them from their
     * list or adds a new one to it; there is no typing a spot into the trip itself.
     *
     * @var array<int, array{label:string, address:string, province:string, municipality_id:string, lat:string, lng:string, time:string, note:string, image:mixed}>
     */
    public array $meetups = [];

    /** Where the trip ends, and when. Separate from pickups: the return leg is its own thing. */
    public array $dropoffs = [];

    public array $departures = [
        ['starts_at' => '', 'ends_at' => '', 'capacity' => 12],
    ];

    public string $price = '';

    /**
     * Optional price windows. Empty means one flat price; otherwise the tier whose window
     * covers today is what a joiner is charged, so an early-bird rate expires on its own.
     *
     * A window is counted back from the trip, in days, never typed as dates: the form publishes one trip per date, and a
     * date typed once would be the same on every run. Each trip gets dates of its own when it is saved.
     *
     * @var array<int, array{label:string, amount:string, from_days:string, until_days:string}>
     */
    public array $priceTiers = [];

    /** Blank = pay in full. A figure holds a place and the balance is settled later. */
    public string $deposit = '';

    /*
     * Payment deadlines, one per payment type.
     *
     * Each is a mode ('none'; 'relative', hours after the host says yes; 'tripday', the day each date starts; or 'before',
     * a number of days ahead of each date) plus the field that mode uses, rather than one clever field that means different
     * things — a host switching from "48 hours" to "on trip day" and back should find their earlier hours still there, not
     * silently reinterpreted as the other kind. There is no calendar date to type: the form publishes one trip per date, so
     * one date would be the deadline of every run. 'none' is the default and stays the common case: plenty of hosts just
     * chase people in chat.
     */
    public string $downpaymentDueMode = 'none';

    public string $downpaymentDueHours = '';

    public string $downpaymentDueDays = '';

    public string $fullDueMode = 'none';

    public string $fullDueHours = '';

    public string $fullDueDays = '';

    /**
     * How a registration becomes a seat. 'auto' (the default) grants the seat the moment someone books and gives them
     * `proofHours` to send proof of payment, or it is released; 'manual' leaves every booking a request until the host confirms.
     * Hours are kept as typed, like the deadlines beside them, and only used while the mode is 'auto'.
     */
    public string $confirmMode = 'auto';

    public string $proofHours = '48';

    // Step 6 — publish: who can find the trip in a listing. Listing control only; its link opens for anyone.
    public string $visibility = Visibility::PUBLIC;

    /** A Visibility::WINDOWS key, or 'keep' to leave the opening date an edited followers-first schedule already has. */
    public string $followersWindow = self::DEFAULT_WINDOW;

    /** When the schedule being edited opens to everyone, as the host reads it ("5 Dec, 6:00 pm"). Labels the 'keep' option and nothing else. */
    public ?string $currentOpensAt = null;

    /** The window a followers-first trip gets unless the host picks another. */
    private const DEFAULT_WINDOW = '3d';

    /**
     * Canonical shape for a pickup / drop-off row.
     *
     * Every row that enters state — a fresh one, a preset, a restored draft, a copied
     * trip — is merged over this. Hand-built rows are how `time` went missing from
     * copied trips and crashed the summary with "Undefined array key".
     *
     * `province` is only there for the town select: the town (`municipality_id`) carries its province, so the province
     * is never saved. Both are strings, like `lat` and `lng`, because a select hands the form a string.
     */
    public const BLANK_SPOT = [
        'id' => null, 'label' => '', 'address' => '', 'province' => '', 'municipality_id' => '', 'lat' => '', 'lng' => '', 'time' => '',
        'note' => '', 'image' => null,
    ];

    /**
     * Rows in the canonical shape. A row with no name is dropped: a draft from when the form opened with a blank row to type
     * into would otherwise show it as a point with nothing in it.
     *
     * @param  iterable<array<string, mixed>>  $rows
     */
    private function spotRows(iterable $rows): array
    {
        return collect($rows)
            ->map(fn ($row) => array_merge(self::BLANK_SPOT, array_intersect_key((array) $row, self::BLANK_SPOT)))
            ->filter(fn ($row) => filled($row['label']))
            ->values()
            ->all();
    }

    // ── destinations ────────────────────────────────────────────────
    public function addDestination(int $placeId): void
    {
        if (collect($this->destinations)->contains('place_id', $placeId)) {
            return;
        }

        // every stop is at least a day; the host adds more and describes each one
        $this->destinations[] = ['place_id' => $placeId, 'days' => [''], 'day_notes' => ['']];

        $this->prefillFromPlace(Place::find($placeId));
    }

    /** A place the host just added, or picked from the add form's look-alikes. */
    #[On('place-added')]
    public function onPlaceAdded(int $placeId): void
    {
        $this->addDestination($placeId);
        $this->saveDraft();
    }

    /** Places on this trip that are hikes, in itinerary order. One trail card each. */
    public function getHikeStopsProperty()
    {
        $ids = collect($this->destinations)->pluck('place_id')->filter();

        if ($ids->isEmpty()) {
            return collect();
        }

        $places = Place::whereIn('id', $ids)->where('category', 'hike')->get()->keyBy('id');

        return $ids->map(fn ($id) => $places[$id] ?? null)->filter()->values();
    }

    /**
     * Copy across what the app already knows about the destination. Height and region are
     * properties of the mountain, not of this trip — asking the host to retype them is
     * busywork. Only ever fills blanks: anything the host has typed wins.
     *
     * @var list<string> fields filled from the place, so the view can mark them as such
     */
    public array $prefilled = [];

    protected function prefillFromPlace(?Place $place): void
    {
        if (! $place) {
            return;
        }

        if (blank($this->title)) {
            $this->title = $place->name;
            $this->prefilled[] = 'title';
        }

        if ($place->category !== 'hike') {
            return;
        }

        $this->hikes[$place->id] ??= self::BLANK_HIKE;

        // the jump-off starts in the mountain's own town; most trails start there or next to it, and the host moves it
        if ($place->municipality_id && blank($this->hikes[$place->id]['municipality_id'] ?? null)) {
            $this->hikes[$place->id]['province'] = (string) $place->province;
            $this->hikes[$place->id]['municipality_id'] = (string) $place->municipality_id;
        }

        if ($place->elevation_m && blank($this->hikes[$place->id]['masl'])) {
            $this->hikes[$place->id]['masl'] = (string) $place->elevation_m;
            $this->prefilled[] = "hikes.{$place->id}.masl";
        }

        $this->prefilled = array_values(array_unique($this->prefilled));
    }

    /** The host edited a prefilled field, so stop calling it prefilled. */
    public function updated(string $key): void
    {
        $this->prefilled = array_values(array_diff($this->prefilled, [$key]));

        $this->saveDraft();
    }

    public function addDay(int $i): void
    {
        $this->destinations[$i]['days'][] = '';
        $this->alignNotes($i);
        $this->saveDraft();
    }

    /** Keep a stop's notes one for one with its days: a draft or a trip from before notes existed has fewer. */
    private function alignNotes(int $i): void
    {
        $this->destinations[$i]['day_notes'] = TripDestination::alignNotes($this->destinations[$i]['days'] ?? [], $this->destinations[$i]['day_notes'] ?? []);
    }

    public function removeDay(int $i, int $d): void
    {
        // a stop always keeps at least one day, or it stops being a stop
        if (count($this->destinations[$i]['days'] ?? []) <= 1) {
            return;
        }

        $this->alignNotes($i);
        unset($this->destinations[$i]['days'][$d], $this->destinations[$i]['day_notes'][$d]);
        $this->destinations[$i]['days'] = array_values($this->destinations[$i]['days']);
        $this->destinations[$i]['day_notes'] = array_values($this->destinations[$i]['day_notes']);
        $this->saveDraft();
    }

    public function removeDestination(int $i): void
    {
        unset($this->destinations[$i]);
        $this->destinations = array_values($this->destinations);
    }

    public function moveDestination(int $i, int $direction): void
    {
        $target = $i + $direction;

        if (! isset($this->destinations[$i], $this->destinations[$target])) {
            return;
        }

        [$this->destinations[$i], $this->destinations[$target]] = [$this->destinations[$target], $this->destinations[$i]];
    }

    // ── repeaters ───────────────────────────────────────────────────
    public function addInclusion(): void
    {
        $this->inclusions[] = ['label' => '', 'note' => '', 'image' => null];
    }

    public function removeInclusion(int $i): void
    {
        unset($this->inclusions[$i]);
        $this->inclusions = array_values($this->inclusions);
    }

    /** Chooses one of the host's saved points for this trip, as a copy: changing the point later does not change the trip. */
    public function addSpot(string $kind, int $pointId): void
    {
        abort_unless(in_array($kind, HostMeetupPreset::KINDS, true), 404);

        $point = Auth::user()->pointsOf($kind)->with('municipality')->findOrFail($pointId);
        $rows = $kind === 'dropoff' ? 'dropoffs' : 'meetups';

        $this->{$rows} = $this->withPoints($this->{$rows}, [$point]);
        $this->saveDraft();
    }

    /** Takes a chosen point off this trip. The saved point stays in the host's list. */
    public function removeSpot(string $kind, int $i): void
    {
        $rows = $kind === 'dropoff' ? 'dropoffs' : 'meetups';

        unset($this->{$rows}[$i]);
        $this->{$rows} = array_values($this->{$rows});
        $this->saveDraft();
    }

    /** A point the host just made in the "add a point" dialog is chosen for this trip at once. */
    #[On('point-saved')]
    public function pointSaved(string $kind, int $id): void
    {
        $this->addSpot($kind, $id);
    }

    /**
     * Rows with these saved points added, each a copy. A point the trip already has, the same name in the same town, is not added a
     * second time: that is how the points marked "always" can be put on a trip that was copied from one that already chose them.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  iterable<HostMeetupPreset>  $points
     */
    private function withPoints(array $rows, iterable $points): array
    {
        foreach ($points as $point) {
            if (collect($rows)->contains(fn (array $row) => $this->spotKey($row['label'] ?? '', $row['municipality_id'] ?? '') === $this->spotKey($point->label, $point->municipality_id))) {
                continue;
            }

            $rows[] = array_merge(self::BLANK_SPOT, [
                'label' => $point->label,
                'address' => (string) $point->address,
                // a point saved before the town was asked for has none, and its row asks for it
                'province' => (string) $point->municipality?->province,
                'municipality_id' => (string) $point->municipality_id,
                'lat' => (string) ($point->lat ?? ''),
                'lng' => (string) ($point->lng ?? ''),
                'note' => (string) $point->note,
                // the saved photo's path: storeImage copies the file when the trip is published
                'image' => $point->image,
            ]);
        }

        return $rows;
    }

    /** What makes two points the same one: the name, whatever its case, in the same town. */
    private function spotKey(string $label, mixed $town): string
    {
        return Str::lower(trim($label)).'|'.$town;
    }

    /**
     * The host's saved points of one kind that this trip has not chosen yet, as the search under the chosen ones lists them.
     *
     * @param  array<int, array<string, mixed>>  $rows  the points the trip has chosen
     * @return array<int, array{id:int, label:string, where:string, pinned:bool, always:bool}>
     */
    private function pointChoices(string $kind, array $rows): array
    {
        $taken = collect($rows)->map(fn ($row) => $this->spotKey($row['label'] ?? '', $row['municipality_id'] ?? ''))->all();

        return Auth::user()->pointsOf($kind)->with('municipality')->orderBy('label')->get()
            ->reject(fn ($point) => in_array($this->spotKey($point->label, $point->municipality_id), $taken, true))
            ->map(fn ($point) => [
                'id' => $point->id,
                'label' => $point->label,
                'where' => $point->fullAddress(),
                'pinned' => (bool) ($point->lat && $point->lng),
                'always' => $point->always_include,
            ])
            ->values()
            ->all();
    }

    /** Starts a new trip with the points marked "always" already chosen. An edit or a restored draft keeps what it has. */
    private function chooseAlwaysPoints(): void
    {
        foreach (['meetups' => 'pickup', 'dropoffs' => 'dropoff'] as $rows => $kind) {
            $this->{$rows} = $this->withPoints($this->{$rows}, Auth::user()->pointsOf($kind)->always()->with('municipality')->orderBy('id')->get());
        }
    }

    public function addTier(): void
    {
        // first tier defaults to the flat price so the host edits rather than retypes
        $this->priceTiers[] = [
            'label' => $this->priceTiers === [] ? 'Early bird' : 'Regular',
            'amount' => $this->priceTiers === [] ? $this->price : '',
            'from_days' => '',
            'until_days' => '',
        ];
        $this->saveDraft();
    }

    public function removeTier(int $i): void
    {
        unset($this->priceTiers[$i]);
        $this->priceTiers = array_values($this->priceTiers);
        $this->saveDraft();
    }

    public function addDeparture(): void
    {
        $this->departures[] = ['starts_at' => '', 'ends_at' => '', 'capacity' => 12];

        // A row with no dates is not a departure yet, so the page opens the calendar on it at once.
        $this->dispatch('departure-added', index: array_key_last($this->departures));
    }

    public function removeDeparture(int $i): void
    {
        unset($this->departures[$i]);
        $this->departures = array_values($this->departures);
    }

    /**
     * Rules for an image field that may hold either a fresh upload or a storage path
     * carried over from a copied trip. A path is already stored and was validated when it
     * was first uploaded, so it passes straight through.
     */
    private function imageRules(int $maxKb = 5120): array
    {
        return ['nullable', function (string $attribute, $value, Closure $fail) use ($maxKb) {
            if ($value === null || is_string($value)) {
                return;
            }

            $check = validator(['f' => $value], ['f' => ['image', 'max:'.$maxKb]]);

            if ($check->fails()) {
                $fail($check->errors()->first('f'));
            }
        }];
    }

    /**
     * Put an image on the public disk and return its path.
     *
     * A copied trip hands us the original's path. We copy the file rather than pointing
     * both trips at it, so removing one trip's photo can never blank the other's.
     */
    private function storeImage(mixed $value, string $dir): ?string
    {
        if ($value instanceof TemporaryUploadedFile) {
            return $value->store($dir, 'public');
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($value)) {
            return null;
        }

        $copy = $dir.'/'.Str::random(40).'.'.pathinfo($value, PATHINFO_EXTENSION);
        $disk->copy($value, $copy);

        return $copy;
    }

    // ── validation ──────────────────────────────────────────────────
    protected function validationAttributes(): array
    {
        return [
            'destinations' => 'destinations',
            'title' => 'trip title',
            'price' => 'price',
            'cover' => 'cover photo',
            'photos.*' => 'photo',
            'inclusions.*.label' => 'inclusion name',
            'inclusions.*.image' => 'inclusion photo',
            'meetups.*.label' => 'meetup name',
            'meetups.*.address' => 'address',
            'meetups.*.province' => 'province',
            'meetups.*.municipality_id' => 'city or municipality',
            'dropoffs.*.province' => 'province',
            'dropoffs.*.municipality_id' => 'city or municipality',
            'hikes.*.province' => 'province',
            'hikes.*.municipality_id' => 'city or municipality',
            'meetups.*.lat' => 'latitude',
            'meetups.*.lng' => 'longitude',
            'meetups.*.image' => 'meetup photo',
            'departures.*.starts_at' => 'start date',
            'departures.*.ends_at' => 'last day',
            'departures.*.capacity' => 'capacity',
            'destinations.*.days' => 'days at this stop',
            'destinations.*.days.*' => 'day summary',
            'destinations.*.day_notes.*' => 'day description',
            'deposit' => 'down payment',
            'priceTiers.*.label' => 'tier name',
            'priceTiers.*.amount' => 'tier price',
            'priceTiers.*.from_days' => 'window start',
            'priceTiers.*.until_days' => 'window end',
            'downpaymentDueDays' => 'days before the trip',
            'fullDueDays' => 'days before the trip',
            'proofHours' => 'hours to send proof',
            'meetups.*.time' => 'pickup time',
            'dropoffs.*.label' => 'drop-off name',
            'dropoffs.*.address' => 'drop-off address',
            'dropoffs.*.time' => 'drop-off time',
            'dropoffs.*.lat' => 'drop-off latitude',
            'dropoffs.*.lng' => 'drop-off longitude',
            'dropoffs.*.image' => 'drop-off photo',
            'hike.trail_name' => 'trail name',
            'hike.jump_off' => 'jump-off point',
            'hike.masl' => 'summit height',
            'hike.elevation_gain_m' => 'elevation gain',
            'hike.distance_km' => 'trail distance',
            'hike.duration_hours' => 'trail duration',
            'hike.difficulty' => 'trail difficulty',
            'hike.trail_class' => 'trail class',
            'hike.trail_type' => 'trail shape',
        ];
    }

    protected function messages(): array
    {
        return [
            'price.required' => 'Set a price per person.',
            'price.numeric' => 'The price should be a number, like 2500.',
            'price.min' => 'The price cannot be below 0.',
            'deposit.lte' => 'A down payment cannot be more than the full price.',
            'destinations.required' => 'Add at least one destination.',
            'destinations.min' => 'Add at least one destination.',
            'departures.*.starts_at.required' => 'Every departure needs a start date.',
            'departures.*.starts_at.after' => 'Pick a date after today: a trip that has already started cannot be booked.',
            'meetups.*.province.required_with' => 'Pick the province.',
            'meetups.*.municipality_id.required_with' => 'Pick the city or municipality.',
            'dropoffs.*.province.required_with' => 'Pick the province.',
            'dropoffs.*.municipality_id.required_with' => 'Pick the city or municipality.',
            'hikes.*.province.required_with' => 'Pick the province.',
            'hikes.*.municipality_id.required_with' => 'Pick the city or municipality.',
            'meetups.*.lat.between' => "That doesn't look like a valid map pin. Copy the coordinates from Google Maps.",
            'meetups.*.lng.between' => "That doesn't look like a valid map pin. Copy the coordinates from Google Maps.",
            'meetups.*.lat.numeric' => 'The latitude should be a number like 14.6220.',
            'meetups.*.lng.numeric' => 'The longitude should be a number like 121.0530.',
            'dropoffs.*.lat.between' => "That doesn't look like a valid map pin. Copy the coordinates from Google Maps.",
            'dropoffs.*.lng.between' => "That doesn't look like a valid map pin. Copy the coordinates from Google Maps.",
            'hike.masl.integer' => 'Give the summit height in whole metres, like 2922.',
            'hike.distance_km.numeric' => 'Give the distance in kilometres, like 14.5.',
            'hike.duration_hours.numeric' => 'Give the trail time in hours, like 9 or 4.5.',
        ];
    }

    /** Step 1 — where the trip goes, how long at each stop, and the trail for each hike. */
    protected function validateWhere(): void
    {
        $this->validate([
            'destinations' => ['required', 'array', 'min:1'],
            'destinations.*.place_id' => ['required', 'exists:places,id'],
            'destinations.*.days' => ['array', 'min:1', 'max:60'],
            'destinations.*.days.*' => ['nullable', 'string', 'max:120'],
            'destinations.*.day_notes' => ['nullable', 'array', 'max:60'],
            'destinations.*.day_notes.*' => ['nullable', 'string', 'max:1000'],
            'hikes.*.trail_name' => ['nullable', 'string', 'max:80'],
            'hikes.*.jump_off' => ['nullable', 'string', 'max:120'],
            'hikes.*.masl' => ['nullable', 'integer', 'min:0', 'max:9000'],
            'hikes.*.elevation_gain_m' => ['nullable', 'integer', 'min:0', 'max:9000'],
            'hikes.*.distance_km' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'hikes.*.duration_hours' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'hikes.*.difficulty' => ['nullable', 'integer', 'between:1,9'],
            'hikes.*.trail_class' => ['nullable', 'integer', 'between:1,5'],
            'hikes.*.trail_type' => ['nullable', Rule::in(array_keys(HikeGrades::TRAIL_TYPE))],
            'hikes.*.features' => ['array'],
            'hikes.*.features.*' => [Rule::in(TrailFeatures::keys())],
            'hikes.*.pulag_factors' => ['array'],
            'hikes.*.pulag_factors.*' => [Rule::in(array_keys(HikeGrades::PULAG_FACTORS))],
            ...$this->jumpOffRules(),
        ]);
    }

    /**
     * The jump-off town of each trail card on a mountain in the Philippines that is on the trip: a province, and a town
     * in it, asked for once a line is typed. A mountain abroad has no town on the list to pick, and a card for a stop
     * the host took off the trip is one they can no longer see to fix, so neither is asked. Like a pickup's, the check
     * lives here and never in an updated hook (see townRules).
     *
     * @return array<string, array<int, mixed>>
     */
    private function jumpOffRules(): array
    {
        $cards = $this->hikeStops->where('country', 'Philippines')->pluck('id')->filter(fn ($id) => isset($this->hikes[$id]));
        $inItsProvince = $this->townInItsProvince($cards->map(fn ($id) => $this->hikes[$id]['municipality_id'] ?? null));

        $rules = [];

        foreach ($cards as $id) {
            $rules["hikes.{$id}.province"] = ['nullable', "required_with:hikes.{$id}.jump_off", Rule::in(Provinces::keys())];
            $rules["hikes.{$id}.municipality_id"] = ['nullable', "required_with:hikes.{$id}.jump_off", 'integer', $inItsProvince];
        }

        return $rules;
    }

    /** Step 2 — how the trip is presented: its name, its story and its photos. */
    protected function validateTrip(): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'cover' => $this->imageRules(),
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => $this->imageRules(8192),
        ]);
    }

    /** Step 5 — what a joiner pays, in what pieces and by when. */
    protected function validatePricing(): void
    {
        $this->validate([
            'price' => ['required', 'numeric', 'min:0'],
            'deposit' => ['nullable', 'numeric', 'min:0', 'lte:price'],
            // Only the field its own mode actually uses is required, so switching modes never
            // strands a host behind a complaint about a box they cannot see.
            'downpaymentDueHours' => [
                Rule::requiredIf($this->downpaymentDueMode === 'relative' && $this->deposit !== ''),
                'nullable', 'integer', 'min:1', 'max:'.PaymentTerms::MAX_HOURS,
            ],
            'fullDueHours' => [
                Rule::requiredIf($this->fullDueMode === 'relative'),
                'nullable', 'integer', 'min:1', 'max:'.PaymentTerms::MAX_HOURS,
            ],
            'downpaymentDueDays' => [
                Rule::requiredIf($this->downpaymentDueMode === 'before' && $this->deposit !== ''),
                'nullable', 'integer', 'min:1', 'max:'.PaymentTerms::MAX_DAYS_BEFORE,
            ],
            'fullDueDays' => [
                Rule::requiredIf($this->fullDueMode === 'before'),
                'nullable', 'integer', 'min:1', 'max:'.PaymentTerms::MAX_DAYS_BEFORE,
            ],
            'confirmMode' => ['required', 'in:auto,manual'],
            'proofHours' => [
                Rule::requiredIf($this->confirmMode === 'auto'),
                'nullable', 'integer', 'min:1', 'max:'.Trip::MAX_PROOF_HOURS,
            ],
            'priceTiers' => ['array', 'max:6'],
            'priceTiers.*.label' => ['required_with:priceTiers.*.amount', 'nullable', 'string', 'max:40'],
            'priceTiers.*.amount' => ['required_with:priceTiers.*.label', 'nullable', 'numeric', 'min:0'],
            'priceTiers.*.from_days' => ['nullable', 'integer', 'min:0', 'max:'.PaymentTerms::MAX_DAYS_BEFORE],
            'priceTiers.*.until_days' => [
                'nullable', 'integer', 'min:0', 'max:'.PaymentTerms::MAX_DAYS_BEFORE,
                // counted back from the trip, so a window that starts 10 days out cannot end 20 days out
                function (string $attribute, mixed $value, Closure $fail) {
                    $from = $this->priceTiers[explode('.', $attribute)[1]]['from_days'] ?? '';

                    if (filled($from) && filled($value) && (int) $value > (int) $from) {
                        $fail('A window cannot end before it starts.');
                    }
                },
            ],
        ]);
    }

    /** Step 3 — what joiners get. */
    protected function validateInclusions(): void
    {
        $this->validate([
            'inclusions.*.label' => ['nullable', 'string', 'max:60'],
            'inclusions.*.note' => ['nullable', 'string', 'max:160'],
            'inclusions.*.image' => $this->imageRules(),
        ]);
    }

    /** Does any chosen destination make this a hike? Drives the trail section's visibility. */
    public function getIsHikeProperty(): bool
    {
        $ids = collect($this->destinations)->pluck('place_id')->filter();

        return $ids->isNotEmpty()
            && Place::whereIn('id', $ids)->where('category', 'hike')->exists();
    }

    /**
     * Toggle a packing item.
     *
     * Silently ignores a key that is not in the catalog. The method is reachable from the browser
     * whatever the markup renders, and an unknown key would be stored and then quietly dropped by
     * PackingItems::resolve() — a host would see it save and never appear again.
     */
    public function togglePacking(string $key): void
    {
        if (! in_array($key, PackingItems::keys(), true)) {
            return;
        }

        $this->packing = in_array($key, $this->packing, true)
            ? array_values(array_diff($this->packing, [$key]))
            : [...$this->packing, $key];

        $this->saveDraft();
    }

    public function toggleFeature(int $placeId, string $key): void
    {
        $this->hikes[$placeId] ??= self::BLANK_HIKE;
        $features = $this->hikes[$placeId]['features'];

        $this->hikes[$placeId]['features'] = in_array($key, $features, true)
            ? array_values(array_diff($features, [$key]))
            : [...$features, $key];

        $this->saveDraft();
    }

    /**
     * Seats already held on the departure being edited, which the limit cannot go below. A new trip holds none.
     *
     * Held means booked or requested and not let go of: the same count that fills a departure.
     */
    private function seatsHeld(): int
    {
        if (! $this->isEditing) {
            return 0;
        }

        return (int) Trip::where('host_id', Auth::id())->find($this->editingId)?->departures()->first()?->heldCount();
    }

    /** Step 4 — when, how many, and where it starts and ends. */
    protected function validateLogistics(): void
    {
        $held = $this->seatsHeld();

        $this->validate([
            'departures' => ['required', 'array', 'min:1'],
            // After today: a departure is dated at midnight, so a trip dated today has started and is neither listed nor
            // bookable. An edit never changes the date (the form shows it locked), so only a new trip is held to this.
            'departures.*.starts_at' => ['required', 'date', ...($this->isEditing ? [] : ['after:'.now()->toDateString()])],
            // The calendar cannot pick a last day before the first, but a draft saved under the two date boxes can hold one. An edit
            // is not held to it: its dates are locked, so the host could not put an old one right.
            'departures.*.ends_at' => ['bail', 'nullable', 'date', function (string $attribute, mixed $value, Closure $fail) {
                $start = $this->departures[(int) explode('.', $attribute)[1]]['starts_at'] ?? null;

                if (! $this->isEditing && filled($value) && filled($start) && strtotime($start) !== false && Carbon::parse($value)->lt(Carbon::parse($start))) {
                    $fail('The last day cannot be before the first day.');
                }
            }],
            'departures.*.capacity' => ['bail', 'required', 'integer', 'min:1', 'max:200', function (string $attribute, mixed $value, Closure $fail) use ($held) {
                if ((int) $value < $held) {
                    $fail($held.' seats are held by bookings already, so this cannot go below '.$held.'.');
                }
            }],
            'meetups.*.label' => ['nullable', 'string', 'max:80'],
            'meetups.*.address' => ['nullable', 'string', 'max:160'],
            'meetups.*.note' => ['nullable', 'string', 'max:160'],
            'meetups.*.lat' => ['nullable', 'numeric', 'between:-90,90'],
            'meetups.*.lng' => ['nullable', 'numeric', 'between:-180,180'],
            'meetups.*.time' => ['nullable', 'date_format:H:i'],
            'dropoffs.*.label' => ['nullable', 'string', 'max:80'],
            'dropoffs.*.address' => ['nullable', 'string', 'max:160'],
            'dropoffs.*.note' => ['nullable', 'string', 'max:160'],
            'dropoffs.*.time' => ['nullable', 'date_format:H:i'],
            'dropoffs.*.lat' => ['nullable', 'numeric', 'between:-90,90'],
            'dropoffs.*.lng' => ['nullable', 'numeric', 'between:-180,180'],
            'dropoffs.*.image' => $this->imageRules(),
            'meetups.*.image' => $this->imageRules(),
            ...($this->hasPhilippineStop() ? $this->townRules() : []),
        ]);
    }

    /** Whether a stop is in the Philippines: only then is a pickup or drop-off held to the list of towns. */
    private function hasPhilippineStop(): bool
    {
        return Place::whereIn('id', collect($this->destinations)->pluck('place_id')->filter()->all())->where('country', 'Philippines')->exists();
    }

    /**
     * The lock on a named pickup or drop-off: its province, and a town that is in that province. A row with no name is
     * dropped on publish, so it asks for nothing. The check lives here, on next and publish, and never in an updated
     * hook: when the server changes a key of one of these lists Livewire swaps the whole list in the browser, and what
     * the host typed meanwhile is gone (the picker clears the town itself, in the browser).
     *
     * @return array<string, array<int, mixed>>
     */
    private function townRules(): array
    {
        $inItsProvince = $this->townInItsProvince(collect([...$this->meetups, ...$this->dropoffs])->pluck('municipality_id'));

        $rules = [];

        foreach (['meetups', 'dropoffs'] as $rows) {
            $rules["{$rows}.*.province"] = ["required_with:{$rows}.*.label", Rule::in(Provinces::keys())];
            $rules["{$rows}.*.municipality_id"] = ["required_with:{$rows}.*.label", 'integer', $inItsProvince];
        }

        return $rules;
    }

    /**
     * A rule that fails a town that is not in the province its own row or card names. Every town asked about is read
     * in one query, so the check does not ask once per row.
     *
     * @param  Collection<int, mixed>  $towns  the municipality ids the rows or cards hold, blank or not
     */
    private function townInItsProvince(Collection $towns): Closure
    {
        $provinceOf = Municipality::whereIn('id', $towns->filter(fn ($id) => is_numeric($id))->all())->pluck('province', 'id');

        return function (string $attribute, mixed $town, Closure $fail) use ($provinceOf) {
            if (($provinceOf[(int) $town] ?? null) !== data_get($this, Str::beforeLast($attribute, '.').'.province')) {
                $fail('That city or municipality is not in the province you picked.');
            }
        };
    }

    /** Step 6 — who can find the trip. `required` too: an empty string would slip past `in`. */
    protected function validateListing(): void
    {
        $this->validate([
            'visibility' => ['required', Rule::in(Visibility::keys())],
            'followersWindow' => ['required', Rule::in([...array_keys(Visibility::WINDOWS), 'keep'])],
        ]);
    }

    /**
     * Validate the current step and advance. Steps validate themselves, so inserting or
     * reordering a step never renames a method the views and tests depend on.
     */
    public function next(): void
    {
        try {
            match ($this->step) {
                1 => $this->validateWhere(),
                2 => $this->validateTrip(),
                3 => $this->validateInclusions(),
                4 => $this->validateLogistics(),
                5 => $this->validatePricing(),
                default => null,
            };
        } catch (ValidationException $e) {
            // A long step keeps its fields far above the button that was just pressed, and a message nobody can see reads as a button that
            // does nothing. The page brings the first one into view.
            $this->dispatch('wizard-invalid');

            throw $e;
        }

        $this->step = min(self::LAST_STEP, $this->step + 1);
    }

    /** Jump to a step from the review screen. Never validates: going back is not a commitment. */
    public function goToStep(int $step): void
    {
        $this->step = max(1, min(self::LAST_STEP, $step));
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    /** Soft checklist of what a trip still lacks. Never blocks publishing. */
    public function readiness(): array
    {
        return array_values(array_filter([
            ['Cover photo', (bool) $this->cover],
            ['Carousel photos', count($this->photos) > 0],
            ['Description', filled($this->description)],
            ['Inclusions', collect($this->inclusions)->filter(fn ($c) => filled($c['label'] ?? null))->isNotEmpty()],
            ['Meetup point', collect($this->meetups)->filter(fn ($m) => filled($m['label'] ?? null))->isNotEmpty()],
            // Only a hike can be missing trail detail, so only a hike is nudged about it.
            $this->isHike
                ? ['Trail detail', $this->hikeStops->every(fn ($p) => $this->trailFilledCount($p->id) > 0)]
                : null,
        ]));
    }

    public function publish()
    {
        // Staff may have deleted or merged a stop's place while this form was open.
        if ($this->settlePlaces()) {
            $this->reportRemovedStop();
            $this->saveDraft();

            return null;
        }

        // copyFrom() refuses a taken-down trip when the form opens. An open form, or its saved draft, can outlive that.
        if ($this->copiedFromId && Trip::find($this->copiedFromId)?->isTakenDown()) {
            $this->addError('copiedFromId', 'The trip this was copied from has been taken down, so this copy cannot be published.');

            return null;
        }

        // The review step draws no field, so a step that refuses what the form holds (a draft saved before a rule
        // existed, a title wiped on the way) is shown to the host where its field lives, with the message beside it.
        foreach ([1 => 'validateWhere', 2 => 'validateTrip', 3 => 'validateInclusions', 4 => 'validateLogistics', 5 => 'validatePricing', 6 => 'validateListing'] as $step => $validate) {
            try {
                $this->$validate();
            } catch (ValidationException $e) {
                $this->step = $step;

                throw $e;
            }
        }

        // Free hosts post to a limited number of places at a time. New trips, copies, several dates at once and edits all pass here.
        if (($limit = $this->placeLimit) && $limit['over']) {
            $this->addError('placeLimit', 'Free includes trips to '.HostPlaceLimit::free()." places at a time. This would make {$limit['wouldBe']}. Take a stop off, or go Premium.");
            // so the same publish works once Premium is on
            $this->saveDraft();

            return null;
        }

        $inclusions = array_values(array_filter($this->inclusions, fn ($c) => filled($c['label'] ?? null)));
        $philippine = $this->hasPhilippineStop();
        $meetups = $this->spotsToSave($this->meetups, $philippine);
        $dropoffs = $this->spotsToSave($this->dropoffs, $philippine);

        $trip = DB::transaction(function () use ($inclusions, $meetups, $dropoffs) {
            // One trip per schedule. Every date gets its own row so a host can later give
            // the December run a different van, guide or price from the March one; the
            // shared group id keeps them presentable as a single offering.
            // Editing updates the schedule in place. The trip is never deleted and
            // recreated: reservations hang off its departure, and a fresh row would
            // orphan every booking on it.
            if ($this->isEditing) {
                $trip = Trip::where('host_id', Auth::id())->findOrFail($this->editingId);

                return $this->applyTo($trip, $this->departures[0], $inclusions, $meetups, $dropoffs, listing: $this->listingAttributes($trip));
            }

            $group = (string) Str::uuid();
            // once for the lot: dates published together share one choice and one opening date
            $listing = $this->listingAttributes(null);
            $built = [];

            foreach ($this->departures as $departure) {
                // unsaved: applyTo fills the required columns and saves it
                $trip = new Trip(['host_id' => Auth::id(), 'trip_group_id' => $group]);

                $built[] = $this->applyTo($trip, $departure, $inclusions, $meetups, $dropoffs, listing: $listing);
            }

            return $built[0];
        });

        TripDraft::where('host_id', Auth::id())->delete();
        $this->published = true;

        // A new trip sends its host back to their trips, not out to the public page. That list is in the console they were
        // working in, it is where a missing payment account is said (a held trip has no public page worth looking at), and it
        // opens the new trip's link, ready to hand out. Saving a change to a trip that has been out for weeks is not a launch:
        // that one goes on to the trip page, to see it.
        if (! $this->isEditing) {
            session()->flash('just_published', $trip->id);

            return $this->redirectRoute('host.trips.index', navigate: true);
        }

        // A taken-down trip has no public page to land on (it is a 404), so its host goes back to their list.
        if ($trip->status !== 'published') {
            return $this->redirectRoute('host.trips.index', navigate: true);
        }

        return $this->redirectRoute('trips.show', ['trip' => $trip->slug], navigate: true);
    }

    /**
     * The rows that have a name, ready to save, each with its town as a number or null. The town is kept only on a trip
     * held to the lock: a host may have picked one for a stop they swapped for one abroad since.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    /**
     * Write the form's pickups and drop-offs, keeping each point's row.
     *
     * A joiner's booking points at the pickup and drop-off they chose, so a point the host edits has to stay the same row: its
     * id travels in the form, and a row whose id is one of this trip's points is updated in place. Anything else is new (an id
     * from another trip is no point of this one), and this trip's points the form no longer has are deleted, of either kind.
     */
    private function savePoints(Trip $trip, array $pickups, array $dropoffs): void
    {
        $mine = TripMeetup::where('trip_id', $trip->id)->get()->keyBy('id');
        $kept = [];

        foreach (['pickup' => $pickups, 'dropoff' => $dropoffs] as $kind => $rows) {
            foreach (array_values($rows) as $i => $m) {
                $existing = filled($m['id'] ?? null) ? $mine->get((int) $m['id']) : null;
                $existing = $existing && ! in_array($existing->id, $kept, true) ? $existing : null;

                $fields = [
                    'kind' => $kind,
                    'label' => $m['label'],
                    'address' => ($m['address'] ?? '') ?: null,
                    'municipality_id' => $m['municipality_id'],
                    'lat' => ($m['lat'] ?? '') !== '' ? $m['lat'] : null,
                    'lng' => ($m['lng'] ?? '') !== '' ? $m['lng'] : null,
                    'time' => ($m['time'] ?? '') ?: null,
                    'note' => ($m['note'] ?? '') ?: null,
                    // The photo the point already has stays as it is; anything else is stored (a stored one is copied, so no two
                    // points share a file).
                    'image' => $existing && ($m['image'] ?? null) === $existing->image ? $existing->image : $this->storeImage($m['image'] ?? null, 'meetups'),
                    'position' => $i,
                ];

                if ($existing) {
                    $existing->update($fields);
                    $kept[] = $existing->id;
                } else {
                    $kept[] = TripMeetup::create(['trip_id' => $trip->id, ...$fields])->id;
                }
            }
        }

        TripMeetup::where('trip_id', $trip->id)->whereNotIn('id', $kept)->delete();
    }

    private function spotsToSave(array $rows, bool $philippine): array
    {
        return collect($rows)
            ->filter(fn ($row) => filled($row['label'] ?? null))
            // whole rows, whatever put them in the form
            ->map(fn ($row) => [...self::BLANK_SPOT, ...$row])
            ->map(fn ($row) => [...$row, 'municipality_id' => $philippine && filled($row['municipality_id'] ?? null) ? (int) $row['municipality_id'] : null])
            ->values()
            ->all();
    }

    /**
     * Write the whole form onto one trip and its single schedule.
     *
     * Used for both create and edit. Child rows follow the codebase's delete-and-reinsert
     * convention; the departure is updated rather than replaced so its reservations
     * survive an edit.
     */
    private function applyTo(Trip $trip, array $departure, array $inclusions, array $meetups, array $dropoffs, array $listing): Trip
    {
        // Read before the fill below overwrites it. An unsaved row has no status yet; "archived" was published once.
        $neverPublished = in_array($trip->status, [null, 'draft'], true);

        $trip->fill([
            'place_id' => $this->destinations[0]['place_id'],
            'title' => $this->title,
            'description' => $this->description ?: null,
            'meetup_point' => $meetups[0]['label'] ?? null,
            'price' => $this->price,
            'deposit_amount' => $this->deposit !== '' ? $this->deposit : null,
            // Only the active mode's value is stored; the other is cleared rather than left
            // behind, so a trip cannot end up carrying two contradictory deadlines.
            'downpayment_due_hours' => $this->termHours('downpayment'),
            'downpayment_due_days_before' => $this->termDaysBefore('downpayment'),
            'full_payment_due_hours' => $this->termHours('full'),
            'full_payment_due_days_before' => $this->termDaysBefore('full'),
            'auto_confirm' => $this->confirmMode === 'auto',
            // Kept while the mode is manual too, so a host who switches back finds their window where they left it.
            'proof_window_hours' => is_numeric($this->proofHours) && (int) $this->proofHours > 0
                ? min((int) $this->proofHours, Trip::MAX_PROOF_HOURS)
                : Trip::DEFAULT_PROOF_HOURS,
            // Re-filtered through the catalog on the way in as well as the way out, so a
            // retired key cannot survive in the column after the catalog has moved on.
            'packing_items' => array_values(array_intersect($this->packing, PackingItems::keys())) ?: null,
            'requires_id' => $this->requiresId,
            // Set once. After that moderation owns it, and a save must not put a taken-down trip back.
            ...($neverPublished ? ['status' => 'published'] : []),
            ...$listing,
        ]);

        // keep the stored cover when the host did not touch it
        if ($path = $this->storeImage($this->cover, 'covers')) {
            $trip->cover_photo = $path;
        }

        $trip->save();

        $trip->photos()->delete();
        $trip->inclusionItems()->delete();
        $trip->priceTiers()->delete();

        // The windows are counted back from this trip's own day, so each date a form publishes gets dates of its own. The
        // day is read before anything below saves it: an edit keeps the date it was booked on, a new trip takes the form's.
        $existing = $trip->departures()->first();
        $day = $this->isEditing && $existing ? $existing->starts_at : Carbon::parse($departure['starts_at']);
        $previousEnd = null;

        foreach (array_values(array_filter($this->priceTiers, fn ($t) => filled($t['label'] ?? null) && filled($t['amount'] ?? null))) as $i => $tier) {
            $ends = $this->daysBefore($day, $tier['until_days'] ?? '');
            // A window that names no start picks up the day after the one before it ended: what a host used to type by hand.
            $follows = $previousEnd?->copy()->addDay();
            $starts = $this->daysBefore($day, $tier['from_days'] ?? '') ?? ($follows && (! $ends || $follows->lte($ends)) ? $follows : null);

            $trip->priceTiers()->create([
                'label' => $tier['label'],
                'amount' => $tier['amount'],
                'starts_at' => $starts?->toDateString(),
                'ends_at' => $ends?->toDateString(),
                'position' => $i,
            ]);

            $previousEnd = $ends;
        }

        $trip->syncDestinations($this->destinations);

        // Trail detail hangs off each stop, so a multi-mountain trip keeps one set of
        // numbers per summit. Only written where the host (or the prefill) has content.
        foreach ($trip->destinations()->get() as $destination) {
            if (! isset($this->hikes[$destination->place_id]) || ! $destination->isHike()) {
                continue;
            }

            $row = collect($this->hikeFor($destination->place_id))
                ->except('province')
                ->map(fn ($v) => is_array($v) ? array_values($v) : ($v === '' ? null : $v))
                ->all();

            // The town the card started with is not something the host filled in, so it never makes a row by itself.
            if (collect($row)->except('municipality_id')->filter(fn ($v) => is_array($v) ? $v !== [] : $v !== null)->isNotEmpty()) {
                // The town belongs to the jump-off line: with no line the host has not said where the trail starts,
                // and a mountain abroad has no town on the list.
                $row['municipality_id'] = $destination->place->country === 'Philippines' && filled($row['jump_off']) && $row['municipality_id'] !== null
                    ? (int) $row['municipality_id']
                    : null;

                $destination->hikeDetail()->create($row);
            }
        }

        foreach (array_values($this->photos) as $i => $photo) {
            $trip->photos()->create(['path' => $this->storeImage($photo, 'trips'), 'position' => $i]);
        }

        // Exactly one departure per trip — that is the whole point of the split.
        // Updated, not replaced: reservations reference this row by id ($existing, read above for the price windows).

        // The date is fixed once people can book it. The view hides the input, but the
        // lock has to live here: a tampered payload would otherwise move a date out
        // from under everyone who already reserved a place on it.
        $dates = $this->isEditing && $existing
            ? ['starts_at' => $existing->starts_at, 'ends_at' => $existing->ends_at]
            : ['starts_at' => $departure['starts_at'], 'ends_at' => $departure['ends_at'] ?: null];

        $saved = $trip->departures()->updateOrCreate(
            ['id' => $existing?->id],
            $dates + ['capacity' => (int) $departure['capacity']],
        );

        // Open or full follows the seats, and an edit can change capacity. A new row comes out open, and a
        // cancelled or completed one is left alone.
        app(ReservationService::class)->syncDepartureFullness($saved);

        // Added seats are news to anyone waiting for one. They are told once the save has committed, so a save that
        // fails part way mails nobody.
        if ($existing && $saved->capacity > $existing->capacity) {
            DB::afterCommit(fn () => app(WaitlistService::class)->notifyAvailable($saved->fresh()));
        }

        foreach ($inclusions as $i => $c) {
            $trip->inclusionItems()->create([
                'label' => $c['label'],
                'note' => $c['note'] ?: null,
                'image' => $this->storeImage($c['image'] ?? null, 'inclusions'),
                'position' => $i,
            ]);
        }

        $this->savePoints($trip, $meetups, $dropoffs);

        // The departure exists now, so the URL can carry its date. First publish only: after that the address is on
        // shared links and printed QR codes, so no edit moves it.
        if ($neverPublished) {
            $trip->refreshSlug();
        }

        return $trip;

    }

    /**
     * The listing columns every schedule of one publish shares.
     *
     * Only followers first has an opening date. "keep" leaves the one an edited schedule already has; where
     * there is none to leave (a new trip, or a schedule that was not followers first) it means the default window.
     *
     * @return array{visibility: string, public_at: ?Carbon}
     */
    private function listingAttributes(?Trip $editing): array
    {
        if ($this->visibility !== Visibility::FOLLOWERS) {
            return ['visibility' => $this->visibility, 'public_at' => null];
        }

        $keep = $this->followersWindow === 'keep';
        $kept = ($keep && $editing?->visibility === Visibility::FOLLOWERS) ? $editing->public_at : null;

        return [
            'visibility' => Visibility::FOLLOWERS,
            'public_at' => $kept ?? Visibility::opensAt($keep ? self::DEFAULT_WINDOW : $this->followersWindow),
        ];
    }

    // ── drafts ──────────────────────────────────────────────────────
    // Everything except the uploads, which are temporary files on disk and cannot be
    // meaningfully restored into a fresh browser session.
    private const DRAFT_FIELDS = [
        'destinations', 'title', 'description',
        'inclusions', 'packing', 'requiresId', 'hikes', 'meetups', 'dropoffs', 'departures', 'price', 'priceTiers', 'deposit',
        'downpaymentDueMode', 'downpaymentDueHours', 'downpaymentDueDays',
        'fullDueMode', 'fullDueHours', 'fullDueDays',
        'confirmMode', 'proofHours',
        'visibility', 'followersWindow', 'copiedFromId',
    ];

    public bool $draftRestored = false;

    /**
     * Set when the form has been published. The page keeps this in its snapshot, so the browser's Back button, which brings
     * the page back as it was left, can tell it has been used: it reloads, instead of showing the published trip's details again
     * and saving them as a new draft the moment anything is touched.
     */
    #[Locked]
    public bool $published = false;

    /** Set when editing an existing schedule rather than creating one. */
    #[Locked]
    public ?int $editingId = null;

    /** The trip this form was copied from. Saved with the draft, so a later takedown still reaches the copy. */
    #[Locked]
    public ?int $copiedFromId = null;

    public function mount(?Trip $from = null, ?Trip $trip = null): void
    {
        if ($trip?->exists) {
            abort_unless($trip->host_id === Auth::id(), 403);

            $this->editingId = $trip->id;
            $this->copyFrom($trip, editing: true);

            return;
        }

        if ($from?->exists) {
            $this->copyFrom($from);

            return;
        }

        $this->restoreDraft();

        // A trip started from nothing begins with the points marked "always". A parked draft is left as the host left it, so a
        // point they took off stays off.
        if (! $this->draftRestored) {
            $this->chooseAlwaysPoints();
        }
    }

    public function getIsEditingProperty(): bool
    {
        return $this->editingId !== null;
    }

    /** Snapshot the form. Called on every change, so a lost session costs nothing. */
    public function saveDraft(): void
    {
        // Editing an existing schedule is not a draft — autosaving it would clobber a
        // half-written new trip the host has parked.
        if ($this->isEditing) {
            return;
        }

        $payload = collect(self::DRAFT_FIELDS)
            ->mapWithKeys(fn ($f) => [$f => $this->stripUploads($this->$f)])
            ->all();

        TripDraft::updateOrCreate(
            ['host_id' => Auth::id()],
            ['payload' => $payload, 'step' => $this->step],
        );
    }

    /** Uploads are TemporaryUploadedFile objects — not JSON, and not valid next session. */
    private function stripUploads(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        return collect($value)
            ->map(fn ($v) => is_array($v) ? $this->stripUploads($v) : (is_object($v) ? null : $v))
            ->all();
    }

    protected function restoreDraft(): void
    {
        $draft = TripDraft::where('host_id', Auth::id())->first();

        if (! $draft) {
            return;
        }

        foreach ($draft->payload as $field => $value) {
            if (in_array($field, self::DRAFT_FIELDS, true) && $value !== null) {
                $this->$field = $value;
            }
        }

        // A draft written before a field existed is missing that key. Normalise on the way
        // back in rather than making every reader defensive.
        // A draft from when a deadline could be one typed date: that host wanted a day, and the day is now the trip's.
        foreach (['downpaymentDueMode', 'fullDueMode'] as $mode) {
            if ($this->$mode === 'fixed') {
                $this->$mode = 'tripday';
            }
        }
        // Price windows were typed as dates until they were counted back from the trip. Count them back from the first date
        // the draft has; with none yet, there is nothing to count from and the window is left open.
        $first = filled($this->departures[0]['starts_at'] ?? null) ? Carbon::parse($this->departures[0]['starts_at']) : null;
        $this->priceTiers = collect($this->priceTiers)->map(fn ($t) => [
            'label' => (string) ($t['label'] ?? ''),
            'amount' => (string) ($t['amount'] ?? ''),
            'from_days' => (string) ($t['from_days'] ?? $this->daysUntil($first, $t['starts_at'] ?? null)),
            'until_days' => (string) ($t['until_days'] ?? $this->daysUntil($first, $t['ends_at'] ?? null)),
        ])->all();
        $this->meetups = $this->spotRows($this->meetups);
        $this->dropoffs = $this->spotRows($this->dropoffs);
        $this->hikes = collect($this->hikes)->map(fn ($h) => array_merge(self::BLANK_HIKE, $h))->all();
        $this->destinations = collect($this->destinations)
            ->map(fn ($d) => array_merge(['place_id' => null, 'days' => [''], 'day_notes' => ['']], $d))
            ->all();
        foreach (array_keys($this->destinations) as $i) {
            $this->alignNotes($i);
        }

        $this->step = $draft->step ?: 1;
        $this->draftRestored = true;

        if ($this->settlePlaces()) {
            $this->reportRemovedStop();
        }
    }

    /**
     * Brings stops up to date with places staff merged or deleted since the form was filled in (PlaceService::settle),
     * and says whether a stop came off.
     */
    private function settlePlaces(): bool
    {
        ['destinations' => $this->destinations, 'hikes' => $this->hikes, 'removed' => $removed]
            = app(PlaceService::class)->settle($this->destinations, $this->hikes);

        return $removed;
    }

    /**
     * What the free plan says about this form, for the notice in the wizard: places used now, places once this trip is
     * published, and whether that would go past the limit. Null when the limit does not apply.
     *
     * @return array{used:int, wouldBe:int, over:bool}|null
     */
    public function getPlaceLimitProperty(): ?array
    {
        if (! $this->limitApplies()) {
            return null;
        }

        $host = Auth::user();
        $editing = $this->isEditing ? Trip::where('host_id', $host->id)->find($this->editingId) : null;
        $places = collect($this->destinations)->pluck('place_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $others = HostPlaceLimit::inUse($host, $editing?->id);

        return [
            'used' => count($editing ? HostPlaceLimit::inUse($host) : $others),
            'wouldBe' => count(array_unique([...$others, ...$places])),
            'over' => ! HostPlaceLimit::allows($host, $places, $editing),
        ];
    }

    /** The limit applies to a trip still to come: an edit of one that has left is never checked. Premium has none. */
    private function limitApplies(): bool
    {
        if (Auth::user()->isPremium()) {
            return false;
        }

        if ($this->isEditing) {
            return Trip::whereKey($this->editingId)->notDeparted()->exists();
        }

        return collect($this->departures)->contains(function (array $date) {
            $start = $date['starts_at'] ?? '';

            return blank($start) || strtotime($start) === false || Carbon::parse($start)->isFuture();
        });
    }

    /** Says why a stop went, on the step where the host can put it right. */
    private function reportRemovedStop(): void
    {
        $this->addError('destinations', 'A stop on this trip was removed from joinr.ph. Check your stops, then publish again.');
        $this->step = 1;
    }

    public function discardDraft(): void
    {
        TripDraft::where('host_id', Auth::id())->delete();

        $this->redirect(request()->header('Referer') ?: route('host.trips.create'), navigate: true);
    }

    /**
     * Start from a trip the host has already run. Hosts repeat the same mountains, and
     * the inclusions, meetups and trail detail are identical every time — so the only
     * thing that genuinely changes is the dates.
     */
    protected function copyFrom(Trip $trip, bool $editing = false): void
    {
        abort_unless($trip->host_id === Auth::id(), 403);
        // A copy would put what moderation took down back up at a new address. Editing the trip itself is still allowed.
        abort_if(! $editing && $trip->isTakenDown(), 403, 'This trip was taken down, so it cannot be copied.');

        $this->copiedFromId = $editing ? null : $trip->id;

        $this->title = $editing ? $trip->title : $trip->title.' (copy)';
        $this->description = (string) $trip->description;
        $this->price = (string) $trip->price;
        $this->deposit = $trip->deposit_amount !== null ? (string) $trip->deposit_amount : '';

        // Whichever field carries a value decides the mode on the way back in.
        $this->downpaymentDueMode = match (true) {
            $trip->downpayment_due_days_before === 0 => 'tripday',
            $trip->downpayment_due_days_before > 0 => 'before',
            $trip->downpayment_due_hours !== null => 'relative',
            default => 'none',
        };
        $this->downpaymentDueHours = (string) ($trip->downpayment_due_hours ?? '');
        $this->downpaymentDueDays = (string) ($trip->downpayment_due_days_before ?: '');

        $this->fullDueMode = match (true) {
            $trip->full_payment_due_days_before === 0 => 'tripday',
            $trip->full_payment_due_days_before > 0 => 'before',
            $trip->full_payment_due_hours !== null => 'relative',
            default => 'none',
        };
        $this->fullDueHours = (string) ($trip->full_payment_due_hours ?? '');
        $this->fullDueDays = (string) ($trip->full_payment_due_days_before ?: '');

        $this->confirmMode = $trip->auto_confirm ? 'auto' : 'manual';
        $this->proofHours = (string) $trip->proofWindowHours();

        // Windows are saved as dates on the trip and held here as days before it, the way they are typed.
        $day = $trip->departure?->starts_at;
        $this->priceTiers = $trip->priceTiers->map(fn ($t) => [
            'label' => $t->label,
            'amount' => (string) $t->amount,
            'from_days' => $this->daysUntil($day, $t->starts_at),
            'until_days' => $this->daysUntil($day, $t->ends_at),
        ])->all();

        $this->destinations = $trip->destinations
            ->map(fn ($d) => ['place_id' => $d->place_id, 'days' => $d->days ?: [''], 'day_notes' => $d->days ? $d->dayNotes() : ['']])
            ->all();

        $this->inclusions = $trip->inclusionItems
            ->map(fn ($c) => ['label' => $c->label, 'note' => (string) $c->note, 'image' => $c->image])
            ->all() ?: $this->inclusions;

        $this->packing = array_values(array_intersect(
            (array) ($trip->packing_items ?? []),
            PackingItems::keys(),
        ));

        $this->requiresId = (bool) $trip->requires_id;

        // What listings do with the schedule right now, so a followers-first window that has already
        // passed reads, and saves, as Everyone. Only an edit of a schedule still inside its window can
        // keep that opening date; a copy starts its own (the default window).
        $this->visibility = $trip->effectiveVisibility();

        if ($editing && $this->visibility === Visibility::FOLLOWERS && $trip->public_at) {
            $this->followersWindow = 'keep';
            $this->currentOpensAt = $trip->public_at->copy()->timezone(TripReminderService::TIMEZONE)->format('j M, g:i a');
        }

        // Photos come across as storage paths, not uploads. The upload component previews
        // them, and publish() copies the file rather than sharing it, so deleting one
        // trip's photo can never blank another's.
        $this->cover = $trip->cover_photo;
        $this->photos = $trip->photos->pluck('path')->all();

        // Drop-offs were being lost entirely on a copy; both kinds come back now. Their towns come with them: a point
        // saved before the town was asked for has none, and the host is asked for it on the next step.
        $trip->loadMissing('meetups.municipality', 'dropoffs.municipality');

        // Only an edit keeps a point's id: the row is the same point, and a booking may point at it. A copy's points are new.
        $fromSpot = fn ($m) => [
            'id' => $editing ? $m->id : null,
            'label' => (string) $m->label,
            'address' => (string) $m->address,
            'province' => (string) $m->municipality?->province,
            'municipality_id' => (string) $m->municipality_id,
            'lat' => (string) $m->lat,
            'lng' => (string) $m->lng,
            'time' => (string) $m->time_label,
            'note' => (string) $m->note,
            'image' => $m->image,
        ];

        $this->meetups = $this->spotRows($trip->meetups->map($fromSpot));
        $this->dropoffs = $this->spotRows($trip->dropoffs->map($fromSpot));

        // A copy is a new schedule, so it gets the points marked "always" the original may not have had. An edit changes a trip as it is.
        if (! $editing) {
            $this->chooseAlwaysPoints();
        }

        // trail detail comes back keyed by place, so a two-summit trip keeps both; a jump-off typed before the town was
        // asked for has none, and the host is asked for it on the next step
        $trip->loadMissing('destinations.hikeDetail.municipality');

        foreach ($trip->destinations as $destination) {
            if (! $hike = $destination->hikeDetail) {
                continue;
            }

            $this->hikes[$destination->place_id] = [
                'trail_name' => (string) $hike->trail_name,
                'jump_off' => (string) $hike->jump_off,
                'province' => (string) $hike->municipality?->province,
                'municipality_id' => (string) $hike->municipality_id,
                'masl' => (string) $hike->masl,
                'elevation_gain_m' => (string) $hike->elevation_gain_m,
                'distance_km' => (string) $hike->distance_km,
                'duration_hours' => (string) $hike->duration_hours,
                'difficulty' => (string) $hike->difficulty,
                'trail_class' => (string) $hike->trail_class,
                'trail_type' => (string) $hike->trail_type,
                'features' => $hike->features ?? [],
                'pulag_factors' => $hike->pulag_factors ?? [],
            ];
        }

        // A copy starts undated: the date is the one thing that must be new. Editing keeps
        // the schedule it is editing.
        $this->departures = [$editing && ($d = $trip->departure)
            ? ['starts_at' => $d->starts_at->toDateString(), 'ends_at' => $d->ends_at?->toDateString() ?: '', 'capacity' => $d->capacity]
            : ['starts_at' => '', 'ends_at' => '', 'capacity' => 12]];
    }

    // ── collapsed-card summaries ────────────────────────────────────
    // Each section of the form collapses to one line. These produce that line, so a
    // host can see what a closed card holds without opening it.

    /**
     * One stop's trail values, always complete. Setting a single field (a wire:model
     * write, or a test) leaves a partial array behind, so every read merges the blanks
     * back in rather than trusting the keys to be there.
     *
     * @return array<string, mixed>
     */
    public function hikeFor(int $placeId): array
    {
        return array_merge(self::BLANK_HIKE, $this->hikes[$placeId] ?? []);
    }

    /**
     * How many of one stop's trail fields carry a value. Drives that card's badge, and the "Trail detail" nudge. The
     * town the card starts with is not one: it is there before the host has typed anything.
     */
    public function trailFilledCount(int $placeId): int
    {
        return collect($this->hikeFor($placeId))
            ->except(['province', 'municipality_id'])
            ->filter(fn ($v) => is_array($v) ? $v !== [] : filled($v))
            ->count();
    }

    public function departureSummary(): string
    {
        $dated = collect($this->departures)->filter(fn ($d) => filled($d['starts_at'] ?? null));

        if ($dated->isEmpty()) {
            return 'No dates yet — at least one is required';
        }

        return $dated->count().' '.Str::plural('date', $dated->count())
            .' · from '.Carbon::parse($dated->first()['starts_at'])->format('j M Y');
    }

    /**
     * The first date the form holds, which a day count is shown against while the host is still typing it. With several dates
     * every one counts back the same way, so one of them is enough to make "30 days before" a day on the calendar.
     */
    private function firstDate(): ?Carbon
    {
        $first = collect($this->departures)->pluck('starts_at')->first(fn ($day) => filled($day));

        return $first ? rescue(fn () => Carbon::parse($first), null, false) : null;
    }

    /** The day that many days before the first date, as "26 Jan", or null while there is no date or no count to go back from. */
    public function dayBefore(mixed $days): ?string
    {
        $first = $this->firstDate();

        return $first && is_numeric($days) && (int) $days >= 0 ? $first->copy()->subDays((int) $days)->format('j M') : null;
    }

    /** "30 days before the trip", and the day it falls on ("9 Jan") once the form has a date to count back from. */
    private function daysWords(mixed $days): string
    {
        $count = (int) $days;
        $on = $this->dayBefore($count);

        return $count.' '.str('day')->plural($count).' before the trip'.($on ? " ({$on})" : '');
    }

    /** One deadline as the payment schedule words it: "on trip day", "7 days before the trip (26 Jan)", "within 48 hours of your go-ahead" or "no deadline". */
    public function dueWords(string $key): string
    {
        abort_unless(in_array($key, ['downpayment', 'full'], true), 404);

        $mode = $this->{$key.'DueMode'};
        $hours = $this->{$key.'DueHours'};
        $days = $this->{$key.'DueDays'};

        return match (true) {
            $mode === 'relative' && is_numeric($hours) && (int) $hours > 0 => 'within '.PaymentTerms::describeHours((int) $hours).($this->confirmMode === 'auto' ? ' of booking' : ' of your go-ahead'),
            $mode === 'before' && is_numeric($days) && (int) $days > 0 => $this->daysWords($days),
            $mode === 'tripday' => 'on trip day',
            default => 'no deadline',
        };
    }

    /**
     * The prices a joiner meets as the trip comes closer: each window in the order it is saved, then the flat price for every
     * other day. Empty while there is no window, since then there is only the one price.
     *
     * @return list<array{name:string, amount:float, when:string}>
     */
    public function priceLadder(): array
    {
        $rows = [];

        foreach ($this->priceTiers as $tier) {
            if (blank($tier['label'] ?? null) || ! is_numeric($tier['amount'] ?? null)) {
                continue;
            }

            $from = $tier['from_days'] ?? '';
            $until = $tier['until_days'] ?? '';

            $rows[] = [
                'name' => (string) $tier['label'],
                'amount' => (float) $tier['amount'],
                'when' => trim((is_numeric($from) ? 'from '.$this->daysWords($from).' ' : '')
                    .(is_numeric($until) && (int) $until > 0 ? 'until '.$this->daysWords($until) : 'until the trip')),
            ];
        }

        if ($rows !== [] && is_numeric($this->price)) {
            $rows[] = ['name' => 'Regular price', 'amount' => (float) $this->price, 'when' => 'all other days'];
        }

        return $rows;
    }

    public function meetupSummary(): string
    {
        $named = collect($this->meetups)->filter(fn ($m) => filled($m['label'] ?? null));

        return $named->isEmpty()
            ? 'No pickup point set'
            : $named->map(fn ($m) => trim($m['label'].' '.(($m['time'] ?? '') ? '· '.$m['time'] : '')))->join(' · ');
    }

    public function dropoffSummary(): string
    {
        $named = collect($this->dropoffs)->filter(fn ($d) => filled($d['label'] ?? null));

        return $named->isEmpty()
            ? 'Not set — joiners won\'t know when they get back'
            : $named->map(fn ($d) => trim($d['label'].' '.(($d['time'] ?? '') ? '· '.$d['time'] : '')))->join(' · ');
    }

    /** A row's address as a joiner will read it: what the host typed, then the town and its province from the list. */
    public function spotAddress(array $row, bool $philippine): string
    {
        $town = $philippine && filled($row['municipality_id'] ?? null) ? Municipality::find($row['municipality_id']) : null;

        return collect([$row['address'] ?? '', $town?->name, $town?->provinceLabel()])->filter()->implode(', ');
    }

    /**
     * The towns of every province a pickup, a drop-off or a trail card has picked, by province: one query for all of
     * them.
     *
     * @return Collection<string, Collection<int, Municipality>>
     */
    private function townsOfRows(): Collection
    {
        $provinces = collect([...$this->meetups, ...$this->dropoffs, ...array_values($this->hikes)])->pluck('province')->filter()->unique()->values();

        return $provinces->isEmpty()
            ? collect()
            : Municipality::whereIn('province', $provinces->all())->orderBy('name')->get(['id', 'name', 'province'])->groupBy('province');
    }

    /** Step 1 summary line: how long the whole itinerary runs. */
    public function lengthSummary(): string
    {
        $days = collect($this->destinations)->sum(fn ($d) => count($d['days'] ?? []));

        return $days.' '.Str::plural('day', $days);
    }

    public function render()
    {
        // Staff may have merged or deleted a stop's place while this form was open, and it must never show blank. Done
        // here and not in rendering(): Livewire copies the form's values into the view once render() returns.
        if ($this->settlePlaces()) {
            $this->reportRemovedStop();
        }

        // Only the stops: the search box asks the server for the rest as a host types.
        $places = Place::with('municipality')->whereIn('id', collect($this->destinations)->pluck('place_id')->filter()->all())->get();
        $philippine = $places->contains('country', 'Philippines');

        return view('livewire.host.trips.create', [
            'places' => $places,
            // A trip with a Philippine stop asks which town each pickup and drop-off is in. The rest is as it was.
            'philippine' => $philippine,
            'towns' => $philippine ? $this->townsOfRows() : collect(),
            // The saved points not yet chosen, for the search under each list of chosen ones.
            'pointChoices' => [
                'pickup' => $this->pointChoices('pickup', $this->meetups),
                'dropoff' => $this->pointChoices('dropoff', $this->dropoffs),
            ],
            'pastTrips' => Trip::collapseSchedules(
                // a taken-down trip is nothing to start a new one from
                Trip::where('host_id', Auth::id())->where('status', '!=', 'archived')->with('departures')->latest()->take(24)->get()
            )->take(4),
            'takenDown' => $this->isEditing && Trip::find($this->editingId)?->isTakenDown(),
            // The review step says so before a host publishes a trip nobody will be shown (Trip::scopePayable).
            'missingPayment' => PaymentDetails::missing(Auth::user()->hostProfile?->payment_methods),
            // Where joiners will be told to send the money: the host's first complete method. Null while there is none.
            'payTo' => collect(Auth::user()->hostProfile?->payment_methods ?? [])->first(fn ($m) => PaymentDetails::methodReady((array) $m)),
        ])->layout('components.layouts.host', ['title' => 'joinr.ph · New trip']);
    }

    /**
     * The hours a term is stored with, or null when it is not expressed that way.
     *
     * A down payment deadline on a trip that takes no down payment is meaningless, so it is
     * dropped rather than saved — otherwise switching a trip to pay-in-full would leave a stale
     * deadline behind, invisible in the form and still stamped onto every new booking.
     */
    private function termHours(string $key): ?int
    {
        if ($key === 'downpayment' && $this->deposit === '') {
            return null;
        }

        $mode = $key === 'downpayment' ? $this->downpaymentDueMode : $this->fullDueMode;
        $value = $key === 'downpayment' ? $this->downpaymentDueHours : $this->fullDueHours;

        return $mode === 'relative' && $value !== '' ? (int) $value : null;
    }

    /**
     * How many days before the trip a term falls due, 0 being the trip's own day, or null when it is not expressed that
     * way. Same drop rule as termHours().
     *
     * Only the count is kept: the day itself is each booking's own date, worked out when the host accepts it.
     */
    private function termDaysBefore(string $key): ?int
    {
        if ($key === 'downpayment' && $this->deposit === '') {
            return null;
        }

        $mode = $key === 'downpayment' ? $this->downpaymentDueMode : $this->fullDueMode;
        $value = $key === 'downpayment' ? $this->downpaymentDueDays : $this->fullDueDays;

        return match (true) {
            $mode === 'tripday' => 0,
            $mode === 'before' && $value !== '' => (int) $value,
            default => null,
        };
    }

    /** The day that many days before the trip, or null when the form left the count blank. */
    private function daysBefore(Carbon $day, mixed $days): ?Carbon
    {
        return filled($days) ? $day->copy()->subDays((int) $days) : null;
    }

    /** How many days before the trip a date falls, as the form holds it: blank when either is missing, 0 for a date past the trip. */
    private function daysUntil(?Carbon $day, mixed $date): string
    {
        if (! $day || blank($date)) {
            return '';
        }

        $days = (int) round(Carbon::parse($date)->startOfDay()->diffInDays($day->copy()->startOfDay(), false));

        return (string) min(max($days, 0), PaymentTerms::MAX_DAYS_BEFORE);
    }
}
