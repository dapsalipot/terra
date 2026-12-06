<?php

namespace App\Livewire\Host;

use App\Models\HostProfile;
use App\Models\Municipality;
use App\Models\User;
use App\Support\Accents;
use App\Support\Backdrops;
use App\Support\Handles;
use App\Support\HostCompleteness;
use App\Support\Provinces;
use App\Support\Vibes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Profile extends Component
{
    use WithFileUploads;

    // Identity
    public string $name = '';

    public string $handle = '';

    public string $tagline = '';

    /**
     * What the host typed as their base before the list existed. Shown until they pick a town, and dropped when they
     * save one; never an input, and locked so the browser cannot write it either.
     */
    #[Locked]
    public string $location = '';

    /** A key of Provinces::CATALOG. Only there to pick the town; the town carries its own province. */
    public string $province = '';

    /** The picked town's id, as the select gives it. */
    public string $municipality_id = '';

    public string $bio = '';

    // Personality: what joiners choose between when the trip is the same
    /** @var list<string> keys from App\Support\Vibes */
    public array $vibes = [];

    /** @var list<string> up to three "why join us" lines */
    public array $highlights = ['', '', ''];

    // Look
    public string $accent = Accents::DEFAULT;

    public string $backdrop = Backdrops::DEFAULT;

    public $avatar = null;

    public $cover = null;

    // Links + money
    public array $links = ['instagram' => '', 'facebook' => '', 'website' => ''];

    public string $currency = 'PHP';

    /** Each: label, detail, qr (stored path). */
    public array $payment_methods = [];

    /** Staged QR uploads, keyed by payment-method index. Merged into payment_methods on save. */
    public array $payment_qr = [];

    public function mount(): void
    {
        $user = Auth::user();
        $profile = $user->hostProfile;

        $this->name = $user->name;
        $this->handle = (string) $user->handle;
        $this->tagline = (string) $profile?->tagline;
        $this->location = (string) $profile?->location;
        // a base typed before the list existed opens with both empty, and keeps showing until a town replaces it
        $this->province = (string) $profile?->municipality?->province;
        $this->municipality_id = (string) $profile?->municipality_id;
        $this->bio = (string) $profile?->bio;
        $this->accent = $profile?->accent ?: Accents::DEFAULT;
        $this->backdrop = Backdrops::key($profile?->backdrop);
        $this->vibes = array_values($profile?->vibes ?? []);
        $this->highlights = array_pad(array_slice(array_values($profile?->highlights ?? []), 0, 3), 3, '');
        $this->currency = $profile?->currency ?: 'PHP';
        $this->links = array_merge($this->links, $profile?->links ?? []);
        $this->payment_methods = $profile?->payment_methods ?: [['label' => '', 'name' => '', 'detail' => '', 'qr' => null]];
    }

    public function addPaymentMethod(): void
    {
        $this->payment_methods[] = ['label' => '', 'name' => '', 'detail' => '', 'qr' => null];
    }

    public function removePaymentMethod(int $i): void
    {
        unset($this->payment_methods[$i], $this->payment_qr[$i]);
        $this->payment_methods = array_values($this->payment_methods);
        $this->payment_qr = array_values($this->payment_qr);
    }

    /** Drop a saved QR without touching the rest of the method. */
    public function removeQr(int $i): void
    {
        if ($path = $this->payment_methods[$i]['qr'] ?? null) {
            $this->deleteIfOwned($path);
        }

        $this->payment_methods[$i]['qr'] = null;
        unset($this->payment_qr[$i]);
    }

    public function save(): void
    {
        $user = Auth::user();

        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'handle' => ['required', ...Handles::rules($user->id)],
            'tagline' => ['nullable', 'string', 'max:80'],
            'province' => ['nullable', Rule::in(Provinces::keys())],
            'municipality_id' => ['nullable', 'required_with:province', 'integer', Rule::exists('municipalities', 'id')->where('province', $this->province)],
            'bio' => ['nullable', 'string', 'max:600'],
            'accent' => ['required', Rule::in(Accents::keys())],
            'backdrop' => ['required', Rule::in(Backdrops::keys())],
            'vibes' => ['array', 'max:'.Vibes::MAX],
            'vibes.*' => [Rule::in(Vibes::keys())],
            'highlights' => ['array', 'max:3'],
            'highlights.*' => ['nullable', 'string', 'max:80'],
            'currency' => ['required', 'string', 'size:3'],
            'avatar' => ['nullable', 'image', 'max:5120'],
            'cover' => ['nullable', 'image', 'max:8192'],
            'links.*' => ['nullable', 'string', 'max:120'],
            'payment_methods.*.label' => ['nullable', 'string', 'max:40'],
            'payment_methods.*.detail' => ['nullable', 'string', 'max:80'],
            // The account name. A joiner sending to "0917 000 0000" has no way to check they
            // are paying the right person; e-wallets show the name before the money moves.
            'payment_methods.*.name' => ['nullable', 'string', 'max:80'],
            'payment_qr.*' => ['nullable', 'image', 'max:5120'],
        ]);

        $user->fill(['name' => $this->name, 'handle' => $this->handle]);

        if ($this->avatar) {
            $this->deleteIfOwned($user->avatar);
            $user->avatar = $this->avatar->store('avatars', 'public');
        }

        $user->save();

        $profile = $user->hostProfile ?: new HostProfile(['user_id' => $user->id]);

        if ($this->cover) {
            $this->deleteIfOwned($profile->cover_photo);
            $profile->cover_photo = $this->cover->store('covers', 'public');
        }

        $profile->fill([
            'user_id' => $user->id,
            'tagline' => $this->tagline ?: null,
            'municipality_id' => $this->municipality_id === '' ? null : (int) $this->municipality_id,
            // a town replaces what was typed; with no town the old text stays
            'location' => $this->municipality_id === '' ? ($this->location ?: null) : null,
            'bio' => $this->bio ?: null,
            'accent' => $this->accent,
            'backdrop' => $this->backdrop,
            'vibes' => array_values(array_unique($this->vibes)),
            'highlights' => array_values(array_filter(array_map('trim', $this->highlights))),
            'currency' => strtoupper($this->currency),
            'links' => array_filter($this->links),
            // drop rows the host left blank
            'payment_methods' => array_values(array_filter(
                $this->withStagedQrCodes(),
                fn ($m) => filled($m['label'] ?? null) || filled($m['detail'] ?? null),
            )),
        ])->save();

        $this->location = (string) $profile->location;
        $this->reset(['avatar', 'cover']);

        // Said in the toast, which sits where the host is looking: the Save button is at the bottom of a long page,
        // and a note beside the title would be saying it somewhere they cannot see.
        $this->dispatch('notify', 'Profile saved.');
    }

    protected function validationAttributes(): array
    {
        return ['municipality_id' => 'city or municipality'];
    }

    protected function messages(): array
    {
        return [
            ...Handles::messages(),
            'municipality_id.required_with' => 'Pick the city or municipality.',
            'municipality_id.exists' => 'That city or municipality is not in the province you picked.',
        ];
    }

    /**
     * Store any staged QR uploads and fold their paths back into the payment methods,
     * keeping whatever was already saved when no new file was chosen.
     *
     * @return array<int, array{label:string, detail:string, qr:?string}>
     */
    private function withStagedQrCodes(): array
    {
        // Mutate the component's own array, not a copy: if in-memory state drifts from what
        // was persisted, a later removeQr() sees a null path and orphans the file on disk.
        foreach ($this->payment_qr as $i => $file) {
            if (! $file || ! isset($this->payment_methods[$i])) {
                continue;
            }

            $this->deleteIfOwned($this->payment_methods[$i]['qr'] ?? null);
            $this->payment_methods[$i]['qr'] = $file->store('qr', 'public');
        }

        $this->reset('payment_qr');

        return $this->payment_methods;
    }

    /** Remove a superseded upload so old covers/avatars don't pile up on disk. */
    private function deleteIfOwned(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * The host as the directory will draw them, from what is on screen rather than what is saved, so the
     * card changes as they type. Never persisted: it only exists to be rendered.
     */
    private function previewHost(User $user, ?Municipality $town): User
    {
        $host = new User(['name' => $this->name ?: 'Your name']);
        $host->forceFill(['handle' => $this->handle, 'avatar' => $user->avatar]);
        $host->setRelation('hostProfile', (new HostProfile([
            'tagline' => $this->tagline ?: null,
            'location' => $this->location ?: null,
            'municipality_id' => $town?->id,
            'bio' => $this->bio ?: null,
            'accent' => $this->accent,
            'vibes' => $this->vibes,
            'cover_photo' => $user->hostProfile?->cover_photo,
            'rating' => $user->hostProfile?->rating,
            'trips_count' => $user->hostProfile?->trips_count ?? 0,
            'verified_at' => $user->hostProfile?->verified_at,
        ]))->setRelation('municipality', $town));

        return $host;
    }

    public function render()
    {
        $user = Auth::user()->fresh('hostProfile');
        $town = ctype_digit($this->municipality_id) ? Municipality::find((int) $this->municipality_id) : null;
        $previewHost = $this->previewHost($user, $town);

        return view('livewire.host.profile', [
            'user' => $user,
            'palette' => Accents::PALETTE,
            'backdrops' => Backdrops::CATALOG,
            'vibeCatalog' => Vibes::CATALOG,
            'maxVibes' => Vibes::MAX,
            'previewHost' => $previewHost,
            // What joiners are held to: the saved answer, not what is typed and not yet saved.
            'paymentsReady' => (bool) $user->hostProfile?->payments_ready,
            'publishedCount' => $user->trips()->published()->count(),
            'towns' => Municipality::townsOf($this->province),
            'completeness' => HostCompleteness::score([
                'avatar' => filled($user->avatar) || $this->avatar,
                'cover' => filled($user->hostProfile?->cover_photo) || $this->cover,
                'tagline' => $this->tagline,
                'bio' => $this->bio,
                'location' => (string) $previewHost->hostProfile->baseLabel(),
                'vibes' => count($this->vibes),
                'highlights' => count(array_filter(array_map('trim', $this->highlights))),
                'links' => count(array_filter($this->links)),
                'posts' => $user->posts()->count(),
            ]),
        ])->layout('components.layouts.host', ['title' => 'joinr.ph · Profile']);
    }
}
