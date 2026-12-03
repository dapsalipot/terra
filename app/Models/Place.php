<?php

namespace App\Models;

use App\Support\PlaceNames;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class Place extends Model
{
    use HasFactory, HasSlug;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['added_at' => 'datetime', 'checked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // The search and the same-name check compare this, never the typed name. Capped to the column: a name in
        // another script can turn into many more letters than it had.
        static::saving(fn (Place $place) => $place->name_key = Str::limit(PlaceNames::normalize($place->name), 100, ''));
    }

    /** The host who added this place; null for a built-in one, or once that account is deleted. */
    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** The city or municipality it is in; null for a foreign place, or one no one has filed yet. */
    public function municipality()
    {
        return $this->belongsTo(Municipality::class);
    }

    /** Two places can share a name ("White Beach" is on the list many times): the later one's slug names its town. */
    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function (Place $place): string {
                $shared = $place->municipality_id !== null
                    && static::where('name_key', PlaceNames::normalize($place->name))
                        ->when($place->exists, fn ($query) => $query->whereKeyNot($place->getKey()))
                        ->exists();

                return $shared ? $place->name.' '.$place->municipality->name : $place->name;
            })
            ->saveSlugsTo('slug')
            // The source above depends on the other rows, so a place saved for any other reason (an import filling in
            // its elevation) must not take a new slug. A new name or a new town may.
            ->skipGenerateWhen(fn () => $this->exists && $this->slug !== null && ! $this->isDirty(['name', 'municipality_id']));
    }

    public function trips()
    {
        return $this->hasMany(Trip::class);
    }

    /** Places whose name has a word starting with what was typed, the exact name first, then names that start with it. */
    public function scopeMatching(Builder $query, string $typed): Builder
    {
        $key = PlaceNames::normalize($typed);

        // The key is letters, digits and single spaces, so it holds no LIKE wildcard. Typed "%" or "'" leaves nothing.
        if ($key === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where(fn (Builder $q) => $q->where('name_key', 'like', $key.'%')->orWhere('name_key', 'like', '% '.$key.'%'))
            ->orderByRaw('name_key = ? desc', [$key])
            ->orderByRaw('name_key like ? desc', [$key.'%'])
            ->orderBy('name');
    }

    /** The province's name, or null for a place that has none: outside the Philippines, or not matched yet. */
    public function provinceLabel(): ?string
    {
        return $this->province === null ? null : Provinces::label($this->province);
    }

    /** Whether the import or staff vouched for it. A place a host typed is not, until staff confirm it. */
    public function isChecked(): bool
    {
        return $this->checked_at !== null;
    }

    /** "Kabayan, Benguet": where it is, for a card or a result. A town named for the place is not said twice. */
    public function locationLabel(): ?string
    {
        $province = $this->provinceLabel();
        $town = $this->municipality?->name;

        if ($town === null || PlaceNames::normalize($town) === PlaceNames::normalize($this->name)) {
            return $province;
        }

        return $province === null ? $town : $town.', '.$province;
    }
}
