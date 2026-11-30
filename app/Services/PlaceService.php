<?php

namespace App\Services;

use App\Models\Place;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripDestination;
use App\Models\TripDraft;
use App\Models\User;
use App\Support\PlaceCategories;
use App\Support\PlaceNames;
use App\Support\Provinces;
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
     * A new Philippine place that every host can use at once.
     *
     * @throws ValidationException keyed `name`, `province` or `category`
     */
    public function add(User $host, string $name, string $province, string $category): Place
    {
        abort_unless($host->isHost(), 403);

        $input = $this->fields($name, $province, $category);

        if (PlaceNames::isTooBroad($input['name'], $input['category'])) {
            throw ValidationException::withMessages(['name' => 'Name the exact spot, like Mt. Ulap.']);
        }

        if ($twin = PlaceNames::existing($input['name'], $input['province'])) {
            throw ValidationException::withMessages([
                'name' => "{$twin->name} is already in {$twin->provinceLabel()}. Pick it instead.",
            ]);
        }

        $today = now('Asia/Manila')->startOfDay()->utc();

        if (Place::where('added_by', $host->id)->where('added_at', '>=', $today)->count() >= self::DAILY_CAP) {
            throw ValidationException::withMessages([
                'name' => 'You can add up to '.self::DAILY_CAP.' places a day. Try again tomorrow.',
            ]);
        }

        return Place::create($input + [
            'country' => 'Philippines',
            'region' => null,
            'difficulty' => null,
            'added_by' => $host->id,
            'added_at' => now(),
        ]);
    }

    /**
     * Staff fixing a place a host added: the same checks as adding one, except the broad-name rule, because what counts
     * as a destination is theirs to decide.
     *
     * @throws ValidationException keyed `place`, `name`, `province` or `category`
     */
    public function update(Place $place, string $name, string $province, string $category): void
    {
        $this->mustBeHostAdded($place);

        $input = $this->fields($name, $province, $category);

        if ($twin = PlaceNames::existing($input['name'], $input['province'], $place->id)) {
            throw ValidationException::withMessages([
                'name' => "{$twin->name} is already in {$twin->provinceLabel()}. Merge them instead.",
            ]);
        }

        $place->update($input);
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
            $from->delete();
        });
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

            $first->update(['place_id' => $into->id, 'days' => [...($first->days ?? []), ...($second->days ?? [])]]);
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

            $payload['destinations'] = $this->foldStops($stops
                ->map(fn (array $stop) => ($stop['place_id'] ?? null) == $from->id ? ['place_id' => $into->id] + $stop : $stop)
                ->all());

            if (isset($payload['hikes'][$from->id])) {
                $payload['hikes'][$into->id] ??= $payload['hikes'][$from->id];
                unset($payload['hikes'][$from->id]);
            }

            $draft->update(['payload' => $payload]);
        }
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
                $folded[$key]['days'] = [...($folded[$key]['days'] ?? []), ...($stop['days'] ?? [])];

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
     * @return array{name:string, province:string, category:string}
     */
    private function fields(string $name, string $province, string $category): array
    {
        return Validator::make(
            ['name' => Str::squish($name), 'province' => $province, 'category' => $category],
            [
                'name' => ['required', 'string', 'min:2', 'max:80'],
                'province' => ['required', Rule::in(Provinces::keys())],
                'category' => ['required', Rule::in(array_keys(PlaceCategories::CATALOG))],
            ],
            ['province.required' => 'Pick the province it is in.'],
        )->validate();
    }
}
