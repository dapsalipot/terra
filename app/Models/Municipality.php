<?php

namespace App\Models;

use App\Support\PlaceNames;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A city or municipality of the Philippine Standard Geographic Code. Its province is a key of Provinces::CATALOG, so
 * a place, the map and the Explore filter all name a province the same way.
 */
class Municipality extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_city' => 'boolean'];
    }

    protected static function booted(): void
    {
        // What the place search compares a typed town by. An import writes it itself: an upsert saves no model.
        static::saving(fn (Municipality $town) => $town->name_key = PlaceNames::key($town->name));
    }

    public function barangays(): HasMany
    {
        return $this->hasMany(Barangay::class);
    }

    public function scopeInProvince(Builder $query, string $key): Builder
    {
        return $query->where('province', $key);
    }

    public function provinceLabel(): string
    {
        return Provinces::label($this->province) ?? $this->province;
    }

    /** "Kabayan, Benguet" */
    public function label(): string
    {
        return $this->name.', '.$this->provinceLabel();
    }

    /**
     * What a town select for this province lists. Nothing for a province not picked yet.
     *
     * @return Collection<int, Municipality>
     */
    public static function townsOf(string $province): Collection
    {
        return $province === '' ? new Collection : static::inProvince($province)->orderBy('name')->get(['id', 'name']);
    }
}
