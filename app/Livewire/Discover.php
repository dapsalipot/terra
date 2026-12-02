<?php

namespace App\Livewire;

use App\Support\DiscoverFeed;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A feed of full-screen photos from hosts: the ones you follow first, then places new to you. Each screen opens the
 * trip, the host and booking, and the host's written reviews slide up over the feed without leaving it (that panel is
 * Discover\ReviewsPanel, a component of its own).
 *
 * What is shown is worked out by DiscoverFeed. The component only keeps what it has handed out so far, and none of it
 * can be changed from the browser.
 */
class Discover extends Component
{
    /** @var list<array<string, mixed>> the screens handed out so far, as DiscoverFeed shapes them */
    #[Locked]
    public array $screens = [];

    /** @var list<string> their keys, so the next batch never repeats one */
    #[Locked]
    public array $seen = [];

    /** True once a batch came back short: there is nothing more to load. */
    #[Locked]
    public bool $done = false;

    public function mount(): void
    {
        $this->loadMore();
    }

    public function loadMore(): void
    {
        if ($this->done) {
            return;
        }

        $batch = DiscoverFeed::next(Auth::user(), $this->seen);

        $this->screens = [...$this->screens, ...$batch];
        $this->seen = [...$this->seen, ...array_column($batch, 'key')];
        $this->done = count($batch) < DiscoverFeed::BATCH;
    }

    public function render()
    {
        // hosts cannot join a trip, so they get a link to it instead of Book
        return view('livewire.discover', ['viewerIsHost' => Auth::user()?->isHost() ?? false])->layout('components.layouts.site', ['title' => 'joinr.ph · Discover', 'overlayNav' => true, 'footer' => false]);
    }
}
