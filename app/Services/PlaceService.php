<?php

namespace App\Services;

use App\Models\Municipality;
use App\Models\Place;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripDestination;
use App\Models\TripDraft;
use App\Models\User;
use App\Support\PlaceCategories;
use App\Support\PlaceNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Writing places. Hosts add the destinations the built-in list lacks, and staff tidy up after them. */
class PlaceService
{
    /** How many places one host can add in a Philippine day, so that nothing can flood the list. */
    public const DAILY_CAP = 10;

    /**
     * A new Philippine place that every host can use at once. It sits under the city or municipality the host named,
     * and stays unchecked until staff look at it.
     *
     * @throws ValidationException keyed `name`, `municipality_id` or `category`
     */
    public function add(User $host, string $name, int $municipalityId, string $category): Place
    {
        abort_unless($host->isHost(), 403);

        if (! config('joinr.allow_unlisted_places')) {
            throw ValidationException::withMessages([
                'name' => 'New places are closed for now. Email '.config('mail.from.address')." the spot's name and town and we will add it.",
            ]);
        }

        $input = $this->fields($name, $municipalityId, $category);
        $town = Municipality::findOrFail($input['municipality_id']);

        if (PlaceNames::isTooBroad($input['name'], $input['category'])) {
            throw ValidationException::withMessages(['name' => 'Name the exact spot, like Mt. Ulap.']);
        }

        if ($twin = PlaceNames::existing($input['name'], $town->id)) {
            throw ValidationException::withMessages([
                'name' => "{$twin->name} is already in {$town->label()}. Pick it instead.",
            ]);
        }

        $today = now('Asia/Manila')->startOfDay()->utc();

        if (Place::where('added_by', $host->id)->where('added_at', '>=', $today)->count() >= self::DAILY_CAP) {
            throw ValidationException::withMessages([
                'name' => 'You can add up to '.self::DAILY_CAP.' places a day. Try again tomorrow.',
            ]);
        }

        return Place::create([
            'name' => $input['name'],
            'category' => $input['category'],
            'country' => 'Philippines',
            'region' => null,
            'province' => $town->province,
            'municipality_id' => $town->id,
            'difficulty' => null,
            'source' => 'host',
            'checked_at' => null,
            'added_by' => $host->id,
            'added_at' => now(),
        ]);
    }

    /**
     * Staff fixing a place a host added: the same checks as adding one, except the broad-name rule, because what counts
     * as a destination is theirs to decide. Saving it is staff vouching for it.
     *
     * @throws ValidationException keyed `place`, `name`, `municipality_id` or `category`
     */
    public function update(Place $place, string $name, int $municipalityId, string $category): void
    {
        $this->mustBeHostAdded($place);

        $input = $this->fields($name, $municipalityId, $category);
        $town = Municipality::findOrFail($input['municipality_id']);

        if ($twin = PlaceNames::existing($input['name'], $town->id, $place->id)) {
            throw ValidationException::withMessages([
                'name' => "{$twin->name} is already in {$town->label()}. Merge them instead.",
            ]);
        }

        // The slug is built from the town, so a town loaded before the move must not be the one it reads.
        $place->unsetRelation('municipality')->update([
            'name' => $input['name'],
            'category' => $input['category'],
            'province' => $town->province,
            'municipality_id' => $town->id,
            'checked_at' => now(),
        ]);
    }

    /**
     * Staff vouching for a place a host added, as it stands.
     *
     * @throws ValidationException keyed `place`
     */
    public function confirm(Place $place): void
    {
        $this->mustBeHostAdded($place);

        $place->update(['checked_at' => now()]);
    }

    /**
     * Removes a place a host added that no trip uses, with any reviews of it. A saved draft or an open form that still
     * has it drops the stop.
     *
     * @throws ValidationException keyed `place`
     */
    public function delete(Place $place): void
    {
        $this->mustBeHostAdded($place);

        if ($used = $this->tripCounts([$place->id])[$place->id]) {
            throw ValidationException::withMessages([
                'place' => "{$place->name} is used by {$used} ".Str::plural('trip', $used).'. Merge it instead.',
            ]);
        }

        DB::transaction(function () use ($place) {
            $this->reviewsOf($place)->delete();
            $place->delete();
        });
    }

    /**
     * `$from` is a duplicate of `$into`: its trips, stops, reviews and saved drafts move across, and then it goes.
     *
     * @throws ValidationException keyed `place` or `mergeInto`
     */
    public function merge(Place $from, Place $into): void
    {
        $this->mustBeHostAdded($from);

        if ($into->is($from) || $into->country !== 'Philippines' || $into->province === null) {
            throw ValidationException::withMessages(['mergeInto' => 'Pick another Philippine place to merge into.']);
        }

        DB::transaction(function () use ($from, $into) {
            $this->moveStops($from, $into);
            Trip::where('place_id', $from->id)->update(['place_id' => $into->id]);
            $this->moveReviews($from, $into);
            $this->moveDrafts($from, $into);
            $this->rememberMerge($from, $into);
            app(WishlistService::class)->movePlace($from->id, $into->id);
            $from->delete();
        });
    }

    /**
     * A wizard form's stops and trail detail, brought up to date with places staff merged or deleted since it was filled
     * in. A merged place's stop moves to the place it went into, two stops there folding into one; a deleted place's
     * stop comes off. `removed` says whether any came off.
     *
     * @param  array<int, array<string, mixed>>  $stops
     * @param  array<int|string, array<string, mixed>>  $hikes  trail detail, keyed by place id
     * @return array{destinations: array<int, array<string, mixed>>, hikes: array<int|string, array<string, mixed>>, removed: bool}
     */
    public function settle(array $stops, array $hikes): array
    {
        $ids = array_filter(array_map(fn (array $stop) => $stop['place_id'] ?? null, $stops));
        $missing = array_diff($ids, Place::whereKey($ids)->pluck('id')->all());

        if ($missing === [] && count($ids) === count($stops)) {
            return ['destinations' => $stops, 'hikes' => $hikes, 'removed' => false];
        }

        foreach (DB::table('place_merges')->whereIn('from_id', $missing)->pluck('into_id', 'from_id') as $from => $into) {
            [$stops, $hikes] = $this->moveStopsInForm($stops, $hikes, (int) $from, (int) $into);
        }

        $known = Place::whereKey(array_filter(array_column($stops, 'place_id')))->pluck('id');
        [$kept, $off] = collect($stops)->partition(fn (array $stop) => $known->contains($stop['place_id'] ?? null));

        return [
            'destinations' => $kept->values()->all(),
            'hikes' => array_diff_key($hikes, array_flip($off->pluck('place_id')->filter()->all())),
            'removed' => $off->isNotEmpty(),
        ];
    }

    /**
     * How many trips, of any status, use each place as their own or as a stop.
     *
     * @param  list<int>  $placeIds
     * @return array<int, int> place id => trips, zero included
     */
    public function tripCounts(array $placeIds): array
    {
        $uses = DB::table('trips')->select('id as trip_id', 'place_id')
            ->union(DB::table('trip_destinations')->select('trip_id', 'place_id'));

        $counts = DB::query()->fromSub($uses, 'uses')
            ->whereIn('place_id', $placeIds)
            ->groupBy('place_id')
            ->selectRaw('place_id, count(distinct trip_id) as trips')
            ->pluck('trips', 'place_id');

        return collect($placeIds)->mapWithKeys(fn (int $id) => [$id => (int) ($counts[$id] ?? 0)])->all();
    }

    /** The built-in places are seeded, so only the ones hosts added are changed from here. */
    private function mustBeHostAdded(Place $place): void
    {
        if ($place->added_at === null) {
            throw ValidationException::withMessages(['place' => 'Only places that hosts added can be changed here.']);
        }
    }

    /** Stops at `$from` move to `$into`. Where a trip has both, the earlier stop stays, with both sets of days. */
    private function moveStops(Place $from, Place $into): void
    {
        foreach (TripDestination::where('place_id', $from->id)->get() as $stop) {
            $twin = TripDestination::where('trip_id', $stop->trip_id)->where('place_id', $into->id)->first();

            if (! $twin) {
                $stop->update(['place_id' => $into->id]);

                continue;
            }

            [$first, $second] = collect([$stop, $twin])->sortBy([['position', 'asc'], ['id', 'asc']])->values()->all();

            if (! $first->hikeDetail()->exists()) {
                $second->hikeDetail()->update(['trip_destination_id' => $first->id]);
            }

            $first->update([
                'place_id' => $into->id,
                'days' => [...($first->days ?? []), ...($second->days ?? [])],
                'day_notes' => [...$first->dayNotes(), ...$second->dayNotes()],
            ]);
            $second->delete();
        }
    }

    /** A joiner can rate a place once, so where they rated both, the newer rating stays. */
    private function moveReviews(Place $from, Place $into): void
    {
        foreach ($this->reviewsOf($from)->get() as $review) {
            $kept = $this->reviewsOf($into)->where('joiner_id', $review->joiner_id)->first();

            if ($kept && $kept->updated_at->gte($review->updated_at)) {
                $review->delete();

                continue;
            }

            $kept?->delete();
            $review->update(['reviewable_id' => $into->id]);
        }

        app(ReviewService::class)->recompute($into);
    }

    /** Saved wizard forms move too, so a host's half-written trip keeps its stop and trail detail. */
    private function moveDrafts(Place $from, Place $into): void
    {
        // ponytail: one draft per host, read in full. Filter in SQL if that ever hurts.
        foreach (TripDraft::all() as $draft) {
            $payload = $draft->payload;
            $stops = collect($payload['destinations'] ?? []);

            if (! $stops->contains(fn (array $stop) => ($stop['place_id'] ?? null) == $from->id)) {
                continue;
            }

            [$payload['destinations'], $hikes] = $this->moveStopsInForm($stops->all(), $payload['hikes'] ?? [], $from->id, $into->id);

            if (isset($payload['hikes'])) {
                $payload['hikes'] = $hikes;
            }

            $draft->update(['payload' => $payload]);
        }
    }

    /** So that a wizard left open, which may still save the old place, can follow it. Merges of merges point to the end. */
    private function rememberMerge(Place $from, Place $into): void
    {
        DB::table('place_merges')->where('into_id', $from->id)->update(['into_id' => $into->id]);
        DB::table('place_merges')->insert(['from_id' => $from->id, 'into_id' => $into->id]);
    }

    /**
     * A form's stops at `$from` move to `$into`: two stops there fold into one, and the trail detail follows.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int|string, array<string, mixed>>} stops and hikes
     */
    private function moveStopsInForm(array $stops, array $hikes, int $from, int $into): array
    {
        $stops = $this->foldStops(array_map(
            fn (array $stop) => ($stop['place_id'] ?? null) == $from ? ['place_id' => $into] + $stop : $stop,
            $stops,
        ));

        if (isset($hikes[$from])) {
            // the kept place's trail card stays, unless it was left blank
            if (! isset($hikes[$into]) || $this->isBlankTrail($hikes[$into])) {
                $hikes[$into] = $hikes[$from];
            }

            unset($hikes[$from]);
        }

        return [$stops, $hikes];
    }

    /** A trail card the host has not filled in. The town it starts with is not something they filled in. */
    private function isBlankTrail(array $trail): bool
    {
        return collect($trail)->except(['province', 'municipality_id'])->every(fn ($value) => is_array($value) ? $value === [] : blank($value));
    }

    /**
     * One stop per place: a later stop's days join the earlier one's.
     *
     * @param  array<int, array<string, mixed>>  $stops
     * @return list<array<string, mixed>>
     */
    private function foldStops(array $stops): array
    {
        $folded = [];

        foreach ($stops as $stop) {
            $key = $stop['place_id'] ?? null;

            if (isset($folded[$key])) {
                $kept = $folded[$key];
                $folded[$key]['days'] = [...($kept['days'] ?? []), ...($stop['days'] ?? [])];
                $folded[$key]['day_notes'] = [
                    ...TripDestination::alignNotes($kept['days'] ?? [], $kept['day_notes'] ?? []),
                    ...TripDestination::alignNotes($stop['days'] ?? [], $stop['day_notes'] ?? []),
                ];

                continue;
            }

            $folded[$key] = $stop;
        }

        return array_values($folded);
    }

    private function reviewsOf(Place $place): Builder
    {
        return Review::where('reviewable_type', Place::class)->where('reviewable_id', $place->id);
    }

    /**
     * What a place is made of, checked, with the name's spaces tidied.
     *
     * @return array{name:string, municipality_id:int, category:string}
     */
    private function fields(string $name, int $municipalityId, string $category): array
    {
        $town = 'Pick the city or municipality it is in.';

        return Validator::make(
            ['name' => Str::squish($name), 'municipality_id' => $municipalityId, 'category' => $category],
            [
                'name' => ['required', 'string', 'min:2', 'max:80'],
                'municipality_id' => ['required', 'integer', Rule::exists('municipalities', 'id')],
                'category' => ['required', Rule::in(array_keys(PlaceCategories::CATALOG))],
            ],
            ['municipality_id.required' => $town, 'municipality_id.integer' => $town, 'municipality_id.exists' => $town],
        )->validate();
    }
}
