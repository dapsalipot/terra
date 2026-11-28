<?php

namespace App\Models;

use App\Support\Provinces;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class Place extends Model
{
    use HasFactory, HasSlug;

    protected $guarded = [];

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()->generateSlugsFrom('name')->saveSlugsTo('slug');
    }

    public function trips()
    {
        return $this->hasMany(Trip::class);
    }

    /** The province's name, or null for a place that has none: outside the Philippines, or not matched yet. */
    public function provinceLabel(): ?string
    {
        return $this->province === null ? null : Provinces::label($this->province);
    }
}
