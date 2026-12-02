<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\DiscoverFeed;
use App\Support\DiscoverReviews;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A feed of full-screen photos from hosts: the ones you follow first, then places new to you. Each screen opens the
 * trip, the host and booking, and the host's written reviews slide up over the feed without leaving it.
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

    /** The host whose reviews are open, if any. */
    #[Locked]
    public ?int $reviewsHostId = null;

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

    public function openReviews(int $hostId): void
    {
        abort_unless(collect($this->screens)->contains(fn (array $screen) => $screen['host']['id'] === $hostId), 404);

        $this->reviewsHostId = $hostId;
    }

    public function closeReviews(): void
    {
        $this->reviewsHostId = null;
    }

    public function render()
    {
        $reviews = $this->reviewsHostId
            ? DiscoverReviews::for(User::findOrFail($this->reviewsHostId), Auth::user())
            : null;

        $reviewsHost = $this->reviewsHostId
            ? collect($this->screens)->first(fn (array $screen) => $screen['host']['id'] === $this->reviewsHostId)['host'] ?? null
            : null;

        return view('livewire.discover', [
            'reviews' => $reviews,
            'reviewsHost' => $reviewsHost,
            // hosts cannot join a trip, so they get a link to it instead of Book
            'viewerIsHost' => Auth::user()?->isHost() ?? false,
        ])->layout('components.layouts.site', ['title' => 'joinr.ph · Discover', 'overlayNav' => true, 'footer' => false]);
    }
}
