<?php

namespace App\Livewire\Discover;

use App\Models\User;
use App\Support\DiscoverReviews;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The reviews that slide up over Discover. A component of its own, so that opening and closing them never redraws the
 * feed behind: the page tells it which host with an event, and what it shows is DiscoverReviews' to say.
 */
class ReviewsPanel extends Component
{
    #[Locked]
    public ?int $hostId = null;

    #[On('open-reviews')]
    public function open(int $hostId): void
    {
        abort_unless(User::where('role', 'host')->whereNull('suspended_at')->whereKey($hostId)->exists(), 404);

        $this->hostId = $hostId;
    }

    #[On('close-reviews')]
    public function close(): void
    {
        $this->hostId = null;
    }

    public function render()
    {
        $host = $this->hostId ? User::find($this->hostId) : null;

        return view('livewire.discover.reviews-panel', [
            'host' => $host,
            'reviews' => $host ? DiscoverReviews::for($host, Auth::user()) : null,
        ]);
    }
}
