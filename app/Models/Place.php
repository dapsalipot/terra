<?php

namespace App\Models;

use App\Support\PlaceNames;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
        static::saving(fn (Place $place) => $place->name_key = PlaceNames::key($place->name));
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

    /**
     * The places a typed search might mean. Each word typed has to start a word of the place's name, of another name
     * for it, of the town it is in, or of its province's name: "la union" lists what is in La Union, "malay" what is in
     * Malay, "underground river" the place that goes by it. The better known come first, then the closer the name is to
     * what was typed (the exact name, a name that starts with it, a name that holds it), a spot before a town, then the
     * shorter name.
     */
    public function scopeMatching(Builder $query, string $typed): Builder
    {
        $key = PlaceNames::normalize($typed);

        // The key is letters, digits and single spaces, so it holds no LIKE wildcard. Typed "%" or "'" leaves nothing.
        if ($key === '') {
            return $query->whereRaw('1 = 0');
        }

        foreach (explode(' ', $key) as $word) {
            $provinces = Provinces::startingWith($word);

            $query->where(function (Builder $q) use ($word, $provinces) {
                $q->where('places.name_key', 'like', $word.'%')
                    ->orWhere('places.name_key', 'like', '% '.$word.'%')
                    ->orWhere('places.alias_key', 'like', '%|'.$word.'%')
                    ->orWhere('places.alias_key', 'like', '% '.$word.'%')
                    ->orWhereIn('places.municipality_id', fn ($towns) => $towns->select('id')->from('municipalities')
                        ->where('name_key', 'like', $word.'%')->orWhere('name_key', 'like', '% '.$word.'%'));

                if ($provinces !== []) {
                    $q->orWhereIn('places.province', $provinces);
                }
            });
        }

        return $query
            ->orderByDesc('places.importance')
            ->orderByRaw(
                'case when places.name_key = ? or places.alias_key like ? then 3'
                .' when places.name_key like ? or places.alias_key like ? then 2'
                .' when places.name_key like ? or places.alias_key like ? then 1 else 0 end desc',
                [$key, '%|'.$key.'|%', $key.'%', '%|'.$key.'%', '% '.$key.'%', '% '.$key.'%'],
            )
            ->orderByRaw("case when places.category = 'city' then 1 else 0 end")
            ->orderByRaw('length(places.name_key)')
            ->orderBy('places.name')
            ->orderBy('places.id');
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

    /** What Google is asked for: name, town, province, country. A bare "White Beach" is whichever one it likes best. */
    public function mapQuery(): string
    {
        return implode(', ', array_filter([$this->name, $this->locationLabel(), $this->country]));
    }
}
