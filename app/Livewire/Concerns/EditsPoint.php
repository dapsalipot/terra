<?php

namespace App\Livewire\Concerns;

use App\Models\HostMeetupPreset;
use App\Support\Provinces;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\WithFileUploads;

/**
 * The form for one saved point, a pickup or a drop-off: its fields, its rules and what saving does. The points page and the
 * trip form's own "add a point" dialog both use it, so a point is checked and stored the same way wherever it is made.
 *
 * The town and its province are picked from the list. The province only exists to narrow the towns, so it is never stored.
 */
trait EditsPoint
{
    use WithFileUploads;

    public ?int $editingId = null;

    public string $label = '';

    /** The rest of the address: the town and its province are picked from the list. */
    public string $address = '';

    /** A key of Provinces::CATALOG. Only there to pick the town; the town carries its own province. */
    public string $province = '';

    /** The picked town's id, as the select gives it. */
    public string $municipality_id = '';

    public string $lat = '';

    public string $lng = '';

    public string $note = '';

    /** Whether new trips start with this point already chosen. */
    public bool $always = false;

    public $image = null;

    /** The add and edit form's dialog is up. */
    public bool $open = false;

    /** Which list the point belongs to: 'pickup' or 'dropoff'. */
    abstract protected function pointKind(): string;

    /** Whether the form asks for the town. The points page always does; a trip with no Philippine stop has none to give. */
    protected function asksForTown(): bool
    {
        return true;
    }

    protected function rules(): array
    {
        $town = $this->asksForTown() ? 'required' : 'nullable';

        return [
            'label' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:160'],
            'province' => [$town, Rule::in(Provinces::keys())],
            'municipality_id' => [$town, 'integer', Rule::exists('municipalities', 'id')->where('province', $this->province)],
            'note' => ['nullable', 'string', 'max:160'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'always' => ['boolean'],
            'image' => ['nullable', 'image', 'max:5120'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'label' => 'name',
            'municipality_id' => 'city or municipality',
            'lat' => 'latitude',
            'lng' => 'longitude',
            'image' => 'photo',
        ];
    }

    protected function messages(): array
    {
        return [
            'province.required' => 'Pick the province.',
            'municipality_id.required' => 'Pick the city or municipality.',
            'municipality_id.exists' => 'That city or municipality is not in the province you picked.',
            'lat.between' => "That doesn't look like a valid map pin. Copy the coordinates from Google Maps.",
            'lng.between' => "That doesn't look like a valid map pin. Copy the coordinates from Google Maps.",
            'lat.numeric' => 'The latitude should be a number like 14.6220.',
            'lng.numeric' => 'The longitude should be a number like 121.0530.',
        ];
    }

    /** Puts a saved point into the form to be changed. */
    protected function fillFromPoint(HostMeetupPreset $point): void
    {
        $this->editingId = $point->id;
        $this->label = $point->label;
        $this->address = (string) $point->address;
        // a point saved before the town was asked for opens with both empty, and the host is asked for them on save
        $this->province = (string) $point->municipality?->province;
        $this->municipality_id = (string) $point->municipality_id;
        $this->lat = (string) ($point->lat ?? '');
        $this->lng = (string) ($point->lng ?? '');
        $this->note = (string) $point->note;
        $this->always = (bool) $point->always_include;
        $this->image = null;
        $this->resetValidation();
        $this->open = true;
    }

    /** Shuts the dialog and puts the form back as it was, so the next point starts empty. */
    protected function resetPointForm(): void
    {
        $this->reset(['editingId', 'label', 'address', 'province', 'municipality_id', 'lat', 'lng', 'note', 'always', 'image', 'open']);
        $this->resetValidation();
    }

    /** Checks the form and saves it as one of the host's points, a new one or the one being edited. */
    protected function savePoint(): HostMeetupPreset
    {
        $this->validate();

        $point = $this->editingId
            ? Auth::user()->pointsOf($this->pointKind())->findOrFail($this->editingId)
            : new HostMeetupPreset(['host_id' => Auth::id(), 'kind' => $this->pointKind()]);

        if ($this->image) {
            if ($point->image && Storage::disk('public')->exists($point->image)) {
                Storage::disk('public')->delete($point->image);
            }
            $point->image = $this->image->store('meetups', 'public');
        }

        $point->fill([
            'label' => $this->label,
            'address' => $this->address ?: null,
            'municipality_id' => $this->municipality_id !== '' ? (int) $this->municipality_id : null,
            'note' => $this->note ?: null,
            'lat' => $this->lat !== '' ? $this->lat : null,
            'lng' => $this->lng !== '' ? $this->lng : null,
            'always_include' => $this->always,
        ])->save();

        return $point;
    }
}
