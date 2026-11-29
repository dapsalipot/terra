<?php

namespace App\Livewire\Joiner;

use App\Support\Provinces;
use App\Support\VisitedProvinces;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Your Philippines: the provinces a traveler's own joinr.ph trips have taken them to.
 *
 * The map itself is drawn by the nested MapCanvas. Livewire does not render a child again when its parent
 * updates, so picking a province sends the page and its panel, not the outlines a second time.
 */
class Map extends Component
{
    /** The province whose panel is open. Only select() writes it, so it is null or a province. */
    #[Locked]
    public ?string $selected = null;

    public function mount(): void
    {
        if (Auth::user()->isHost()) {
            $this->redirectRoute('host.dashboard');
        }
    }

    /** Open a province's panel, or close it with null. A key that is no province changes nothing. */
    public function select(?string $key): void
    {
        if ($key === null || Provinces::label($key) !== null) {
            $this->selected = $key;
        }
    }

    /** The step of the map's fill for a count of trips, as the legend has it: 1, 2 to 3, 4 or more. 0 is none. */
    public static function level(int $trips): int
    {
        return match (true) {
            $trips >= 4 => 3,
            $trips >= 2 => 2,
            $trips === 1 => 1,
            default => 0,
        };
    }

    public function render()
    {
        $user = Auth::user();
        $counts = VisitedProvinces::for($user);

        return view('livewire.joiner.map', [
            'counts' => $counts,
            // Only for the panel, and only for a province that has any.
            'trips' => $this->selected && isset($counts[$this->selected])
                ? VisitedProvinces::trips($user, $this->selected)
                : collect(),
            // For the list: the visited ones first, each group in the catalogue's alphabetical order.
            'provinces' => collect(Provinces::CATALOG)->sortBy(fn (string $name, string $key) => isset($counts[$key]) ? 0 : 1),
        ])->layout('components.layouts.site', ['title' => 'joinr.ph · Your Philippines']);
    }
}
