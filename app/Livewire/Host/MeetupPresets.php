<?php

namespace App\Livewire\Host;

use App\Livewire\Concerns\EditsPoint;
use App\Models\HostMeetupPreset;
use App\Models\Municipality;
use App\Support\PlaceNames;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A host's saved points, one list for pickups and one for drop-offs (a page each, tabbed). A point is picked from here when a trip
 * is posted, and one marked "always" is already chosen when a new trip is started.
 */
class MeetupPresets extends Component
{
    use EditsPoint;

    /** Which list this page shows: 'pickup' or 'dropoff'. Set by the route; a browser cannot change it. */
    #[Locked]
    public string $kind = 'pickup';

    /** What is typed to find a point: part of its name, address, town, province or note. */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** One of FILTERS: whether the points with a map pin, or without, are shown. */
    #[Url(except: 'all')]
    public string $filter = 'all';

    public const FILTERS = ['all' => 'All', 'pinned' => 'Pinned', 'unpinned' => 'No pin'];

    /** The words each list is called by on its page. */
    public const WORDS = [
        'pickup' => [
            'tab' => 'Pickup points', 'one' => 'pickup point', 'many' => 'pickup points',
            'sub' => 'Save the places you pick people up, then choose them when you post a trip.',
            'dialog' => 'Where joiners meet you. You choose it from this list when you post a trip.',
            'name' => 'Cubao terminal · 10:00 PM', 'note' => 'Look for the blue van by Gate 2',
            'empty' => 'Add the terminal or trailhead you use most.',
        ],
        'dropoff' => [
            'tab' => 'Drop-off points', 'one' => 'drop-off point', 'many' => 'drop-off points',
            'sub' => 'Save the places you drop people back, then choose them when you post a trip.',
            'dialog' => 'Where joiners are dropped back. You choose it from this list when you post a trip.',
            'name' => 'Victory Liner Cubao', 'note' => 'The van waits at the main gate',
            'empty' => 'Add the terminal or town centre you bring people back to.',
        ],
    ];

    public function mount(string $kind = 'pickup'): void
    {
        abort_unless(isset(self::WORDS[$kind]), 404);

        $this->kind = $kind;
    }

    protected function pointKind(): string
    {
        return $this->kind;
    }

    /** "Add a point": an empty form in the dialog. */
    public function create(): void
    {
        $this->cancel();
        $this->open = true;
    }

    public function edit(int $id): void
    {
        $this->fillFromPoint(Auth::user()->pointsOf($this->kind)->findOrFail($id));
    }

    /** Shuts the dialog and puts the form back as it was, so the next point starts empty. */
    public function cancel(): void
    {
        $this->resetPointForm();
    }

    public function save(): void
    {
        $editing = $this->editingId !== null;

        $this->savePoint();
        $this->cancel();

        // A new point would not show if what was typed or picked left it out, and the host would be told it was saved and see nothing.
        if (! $editing) {
            $this->clear();
        }

        $this->dispatch('notify', ucfirst(self::WORDS[$this->kind]['one']).' saved.');
    }

    /** Back to every point: the way out of a search or a pick that matched nothing. */
    public function clear(): void
    {
        $this->reset('search', 'filter');
    }

    /** Turns "start every new trip with this one chosen" on or off, straight from the card. */
    public function toggleAlways(int $id): void
    {
        $point = Auth::user()->pointsOf($this->kind)->findOrFail($id);
        $point->update(['always_include' => ! $point->always_include]);

        $this->dispatch('notify', $point->always_include
            ? "{$point->label} will be chosen on every new trip."
            : "{$point->label} is no longer chosen automatically.");
    }

    public function delete(int $id): void
    {
        $point = Auth::user()->pointsOf($this->kind)->findOrFail($id);

        if ($point->image && Storage::disk('public')->exists($point->image)) {
            Storage::disk('public')->delete($point->image);
        }

        $point->delete();
        $this->dispatch('notify', ucfirst(self::WORDS[$this->kind]['one']).' deleted.');
    }

    public function render()
    {
        $every = Auth::user()->meetupPresets()->with('municipality')->get();
        $all = $every->where('kind', $this->kind)->values();

        $term = trim($this->search);
        $filter = isset(self::FILTERS[$this->filter]) ? $this->filter : 'all';
        $pinned = fn (HostMeetupPreset $spot) => $spot->lat && $spot->lng;

        $presets = $all
            ->when($filter === 'pinned', fn ($c) => $c->filter($pinned))
            ->when($filter === 'unpinned', fn ($c) => $c->reject($pinned))
            ->when($term !== '', fn ($c) => $c->filter(fn ($spot) => PlaceNames::found($term, $spot->label, $spot->fullAddress(), $spot->note)));

        $words = self::WORDS[$this->kind];

        return view('livewire.host.meetup-presets', [
            'presets' => $presets,
            'filter' => $filter,
            'words' => $words,
            'counts' => ['all' => $all->count(), 'pinned' => $all->filter($pinned)->count(), 'unpinned' => $all->reject($pinned)->count()],
            // How many each list holds, for the tabs.
            'sizes' => ['pickup' => $every->where('kind', 'pickup')->count(), 'dropoff' => $every->where('kind', 'dropoff')->count()],
            // From every point, not the ones shown: a point opened for editing can be one the search has since left out.
            'editing' => $this->editingId ? $all->firstWhere('id', $this->editingId) : null,
            'towns' => Municipality::townsOf($this->province),
        ])->layout('components.layouts.host', ['title' => 'joinr.ph · '.$words['tab']]);
    }
}
