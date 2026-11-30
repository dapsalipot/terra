<?php

namespace App\Services;

use App\Models\Place;
use App\Models\User;
use App\Support\PlaceCategories;
use App\Support\PlaceNames;
use App\Support\Provinces;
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
