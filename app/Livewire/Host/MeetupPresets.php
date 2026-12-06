<?php

namespace App\Livewire\Host;

use App\Models\HostMeetupPreset;
use App\Models\Municipality;
use App\Support\PlaceNames;
use App\Support\Provinces;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class MeetupPresets extends Component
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

    public $image = null;

    /** The add and edit form's dialog is up. */
    public bool $open = false;

    /** What is typed to find a spot: part of its name, address, town, province or note. */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** One of FILTERS: whether the spots with a map pin, or without, are shown. */
    #[Url(except: 'all')]
    public string $filter = 'all';

    public const FILTERS = ['all' => 'All', 'pinned' => 'Pinned', 'unpinned' => 'No pin'];

    protected function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:160'],
            'province' => ['required', Rule::in(Provinces::keys())],
            'municipality_id' => ['required', 'integer', Rule::exists('municipalities', 'id')->where('province', $this->province)],
            'note' => ['nullable', 'string', 'max:160'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'image' => ['nullable', 'image', 'max:5120'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'label' => 'meetup name',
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

    /** "Add a spot": an empty form in the dialog. */
    public function create(): void
    {
        $this->cancel();
        $this->open = true;
    }

    public function edit(int $id): void
    {
        $preset = Auth::user()->meetupPresets()->findOrFail($id);

        $this->editingId = $preset->id;
        $this->label = $preset->label;
        $this->address = (string) $preset->address;
        // a spot saved before the town was asked for opens with both empty, and the host is asked for them on save
        $this->province = (string) $preset->municipality?->province;
        $this->municipality_id = (string) $preset->municipality_id;
        $this->lat = (string) ($preset->lat ?? '');
        $this->lng = (string) ($preset->lng ?? '');
        $this->note = (string) $preset->note;
        $this->image = null;
        $this->resetValidation();
        $this->open = true;
    }

    /** Shuts the dialog and puts the form back as it was, so the next spot starts empty. */
    public function cancel(): void
    {
        $this->reset(['editingId', 'label', 'address', 'province', 'municipality_id', 'lat', 'lng', 'note', 'image', 'open']);
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->validate();

        $editing = $this->editingId !== null;
        $preset = $this->editingId
            ? Auth::user()->meetupPresets()->findOrFail($this->editingId)
            : new HostMeetupPreset(['host_id' => Auth::id()]);

        if ($this->image) {
            if ($preset->image && Storage::disk('public')->exists($preset->image)) {
                Storage::disk('public')->delete($preset->image);
            }
            $preset->image = $this->image->store('meetups', 'public');
        }

        $preset->fill([
            'host_id' => Auth::id(),
            'label' => $this->label,
            'address' => $this->address ?: null,
            'municipality_id' => (int) $this->municipality_id,
            'note' => $this->note ?: null,
            'lat' => $this->lat !== '' ? $this->lat : null,
            'lng' => $this->lng !== '' ? $this->lng : null,
        ])->save();

        $this->cancel();

        // A new spot would not show if what was typed or picked left it out, and the host would be told it was saved and see nothing.
        if (! $editing) {
            $this->clear();
        }

        $this->dispatch('notify', 'Meetup point saved.');
    }

    /** Back to every spot: the way out of a search or a pick that matched nothing. */
    public function clear(): void
    {
        $this->reset('search', 'filter');
    }

    public function delete(int $id): void
    {
        $preset = Auth::user()->meetupPresets()->findOrFail($id);

        if ($preset->image && Storage::disk('public')->exists($preset->image)) {
            Storage::disk('public')->delete($preset->image);
        }

        $preset->delete();
        $this->dispatch('notify', 'Meetup point deleted.');
    }

    public function render()
    {
        $all = Auth::user()->meetupPresets()->with('municipality')->get();

        $term = trim($this->search);
        $filter = isset(self::FILTERS[$this->filter]) ? $this->filter : 'all';
        $pinned = fn (HostMeetupPreset $spot) => $spot->lat && $spot->lng;

        $presets = $all
            ->when($filter === 'pinned', fn ($c) => $c->filter($pinned))
            ->when($filter === 'unpinned', fn ($c) => $c->reject($pinned))
            ->when($term !== '', fn ($c) => $c->filter(fn ($spot) => PlaceNames::found($term, $spot->label, $spot->fullAddress(), $spot->note)));

        return view('livewire.host.meetup-presets', [
            'presets' => $presets,
            'filter' => $filter,
            'counts' => ['all' => $all->count(), 'pinned' => $all->filter($pinned)->count(), 'unpinned' => $all->reject($pinned)->count()],
            // From every spot, not the ones shown: a spot opened for editing can be one the search has since left out.
            'editing' => $this->editingId ? $all->firstWhere('id', $this->editingId) : null,
            'towns' => Municipality::townsOf($this->province),
        ])->layout('components.layouts.host', ['title' => 'joinr.ph · Meetup points']);
    }
}
