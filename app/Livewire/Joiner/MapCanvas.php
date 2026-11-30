<?php

namespace App\Livewire\Joiner;

use Livewire\Component;

/**
 * The drawing on Your Philippines, a component of its own so that its 116 KB of outlines are sent once:
 * Livewire does not render a child again when its parent updates. The picked province is the page's to know,
 * and the browser marks it here, so this has no actions and makes no requests.
 */
class MapCanvas extends Component
{
    /** @var array<string, int> province key => trips there */
    public array $counts = [];

    /** @var list<string> provinces only older trips reached, on a free map */
    public array $locked = [];

    /** The province picked when the page was first drawn. Later picks are marked in the browser. */
    public ?string $selected = null;

    public function render()
    {
        return view('livewire.joiner.map-canvas');
    }
}
