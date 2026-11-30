<?php

namespace App\Livewire\Host\Trips;

use App\Models\Place;
use App\Services\PlaceService;
use App\Support\PlaceNames;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Add a new place" in the trip wizard, for a destination the list lacks. While the name is typed it shows places that
 * look like it, so a host picks one instead of adding it twice. Either way the wizard hears `place-added` and adds it
 * as a stop. A component of its own, so its fields and errors stay out of the trip form and its draft.
 */
class AddPlace extends Component
{
    public bool $adding = false;

    public string $name = '';

    public string $province = '';

    public string $category = 'hike';

    #[On('open-add-place')]
    public function open(string $name = ''): void
    {
        $this->cancel();
        $this->adding = true;
        $this->name = trim($name);
    }

    public function save(PlaceService $places): void
    {
        $place = $places->add(Auth::user(), $this->name, $this->province, $this->category);

        $this->handOver($place->id);
    }

    public function pick(int $placeId): void
    {
        $this->handOver(Place::findOrFail($placeId)->id);
    }

    public function cancel(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    /** An error answers what was last sent, so it goes as soon as any field changes. */
    public function updated(): void
    {
        $this->resetValidation();
    }

    private function handOver(int $placeId): void
    {
        $this->dispatch('place-added', placeId: $placeId);
        $this->cancel();
    }

    public function render()
    {
        $typed = $this->adding && trim($this->name) !== '';

        return view('livewire.host.trips.add-place', [
            'similar' => $typed ? PlaceNames::similar($this->name) : collect(),
            'twin' => $typed && $this->province !== '' ? PlaceNames::existing($this->name, $this->province) : null,
        ]);
    }
}
