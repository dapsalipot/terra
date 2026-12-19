<?php

namespace App\Livewire\Joiner;

use App\Support\PassportStamps;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Your passport: a stamp for each place a traveler's own joinr.ph trips have taken them (PassportStamps). */
class Passport extends Component
{
    /** The place whose panel is open. Only select() writes it, so it is null or a place they hold a stamp for. */
    #[Locked]
    public ?int $selected = null;

    public function mount(): void
    {
        if (Auth::user()->isHost()) {
            $this->redirectRoute('host.dashboard');
        }
    }

    /** Open a stamp's panel, or close it with null. A place they have no stamp for changes nothing. */
    public function select(?int $placeId): void
    {
        if ($placeId === null || PassportStamps::for(Auth::user())->contains('place_id', $placeId)) {
            $this->selected = $placeId;
        }
    }

    public function render()
    {
        $stamps = PassportStamps::for(Auth::user());

        return view('livewire.joiner.passport', [
            'stamps' => $stamps,
            'open' => $this->selected === null ? null : $stamps->firstWhere('place_id', $this->selected),
            // Empty rings finish the last row, four across at the widest, and there are never fewer than two rows.
            'blanks' => max(8, (int) ceil($stamps->count() / 4) * 4) - $stamps->count(),
        ])->layout('components.layouts.site', ['title' => 'joinr.ph · Your passport']);
    }
}
