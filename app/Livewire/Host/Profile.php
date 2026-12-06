<?php

namespace App\Livewire\Host;

use App\Models\HostProfile;
use App\Models\Municipality;
use App\Models\User;
use App\Support\Accents;
use App\Support\Backdrops;
use App\Support\Handles;
use App\Support\HostCompleteness;
use App\Support\HostHighlights;
use App\Support\PlaceNames;
use App\Support\ProfileParts;
use App\Support\Provinces;
use App\Support\Vibes;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class Profile extends Component
{
    use WithFileUploads;

    /** The part being edited (a key of ProfileParts::CATALOG). Empty is the list of parts on a phone, and the first part from lg up. */
    #[Url(as: 'part', except: '', history: true)]
    public string $open = '';

    /** What is typed to find a town, while one is being picked. */
    public string $baseSearch = '';

    /** A line of "why join you" being written, before it is added. */
    public string $ownHighlight = '';

    /** @var array<string, mixed> The form as it was last saved, so the page can tell whether anything has changed. */
    #[Locked]
    public array $saved = [];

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

    // Links
    public array $links = ['instagram' => '', 'facebook' => '', 'website' => ''];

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
        $this->links = array_merge($this->links, $profile?->links ?? []);
        $this->saved = $this->snapshot();
    }

    /** The form as the host would save it. Two of these are equal when nothing has changed. */
    private function snapshot(): array
    {
        return [
            'name' => trim($this->name),
            'handle' => trim($this->handle),
            'tagline' => trim($this->tagline),
            'town' => $this->municipality_id,
            'bio' => trim($this->bio),
            'accent' => $this->accent,
            'backdrop' => $this->backdrop,
            'vibes' => collect($this->vibes)->unique()->sort()->values()->all(),
            'highlights' => $this->highlightLines(),
            'links' => array_filter(array_map('trim', $this->links)),
        ];
    }

    /** @return list<string> the reasons filled in, packed to the front */
    private function highlightLines(): array
    {
        return array_values(array_filter(array_map('trim', $this->highlights), fn (string $line) => $line !== ''));
    }

    /** Whether there is anything to save: a field that differs from what is stored, or a photo waiting to go up. */
    private function isDirty(): bool
    {
        return $this->avatar || $this->cover || $this->snapshot() !== $this->saved;
    }

    /** Throw away what has been changed since the last save and show what is stored. */
    public function discard(): void
    {
        $this->resetErrorBag();
        $this->reset(['avatar', 'cover', 'baseSearch', 'ownHighlight']);
        $this->mount();
    }

    /** The handle is checked as it is typed: it is the address of the page, and a taken one is better heard of now than on Save. */
    public function updatedHandle(): void
    {
        $this->validateOnly('handle', ['handle' => ['required', ...Handles::rules(Auth::id())]]);
    }

    /** The town picked from the search results. It brings its own province, so the host never picks one. */
    public function pickBase(int $id): void
    {
        if (! $town = Municipality::find($id)) {
            return;
        }

        $this->province = $town->province;
        $this->municipality_id = (string) $town->id;
        $this->baseSearch = '';
        $this->resetErrorBag(['province', 'municipality_id']);
    }

    public function clearBase(): void
    {
        $this->province = '';
        $this->municipality_id = '';
        $this->baseSearch = '';
    }

    /**
     * A line of "why join you" tapped on or off. Lines are only ever changed here, by whole list, never typed into
     * `highlights.*` from the browser: a list the server changes while the browser holds a typed key of it is swapped whole,
     * and the typing is lost (see resources/js/join-form.js).
     */
    public function toggleHighlight(string $line): void
    {
        $line = trim($line);
        $lines = $this->highlightLines();
        $at = array_search(Str::lower($line), array_map(Str::lower(...), $lines), true);

        if ($at !== false) {
            unset($lines[$at]);
        } elseif ($line !== '' && mb_strlen($line) <= HostHighlights::LENGTH && count($lines) < HostHighlights::MAX) {
            $lines[] = $line;
        }

        $this->highlights = array_pad(array_values($lines), HostHighlights::MAX, '');
    }

    public function addOwnHighlight(): void
    {
        $this->validateOnly('ownHighlight', ['ownHighlight' => ['required', 'string', 'max:'.HostHighlights::LENGTH]], attributes: ['ownHighlight' => 'line']);

        if (count($this->highlightLines()) >= HostHighlights::MAX) {
            $this->addError('ownHighlight', 'Three reasons is the most. Take one off first.');

            return;
        }

        $this->toggleHighlight($this->ownHighlight);
        $this->reset('ownHighlight');
    }

    public function removeHighlight(int $position): void
    {
        $lines = $this->highlightLines();
        unset($lines[$position]);

        $this->highlights = array_pad(array_values($lines), HostHighlights::MAX, '');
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
            'avatar' => ['nullable', 'image', 'max:5120'],
            'cover' => ['nullable', 'image', 'max:8192'],
            'links.*' => ['nullable', 'string', 'max:120'],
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
            'links' => array_filter($this->links),
        ])->save();

        $this->location = (string) $profile->location;
        $this->reset(['avatar', 'cover']);
        $this->saved = $this->snapshot();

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

    /**
     * The towns the host's search finds: a town whose name holds what was typed, or any town of a province whose name does.
     * Names that start with it come first. Nothing until two letters are typed.
     *
     * @return Collection<int, Municipality>
     */
    private function baseResults(): Collection
    {
        $typed = trim(preg_replace('/[%_\\\\]/', '', $this->baseSearch));

        if (mb_strlen($typed) < 2) {
            return new Collection;
        }

        $provinces = collect(Provinces::CATALOG)->filter(fn (string $label) => PlaceNames::found($typed, $label))->keys()->all();

        return Municipality::query()
            ->where(fn ($query) => $query->where('name', 'like', '%'.$typed.'%')->orWhereIn('province', $provinces))
            ->orderByRaw('name like ? desc', [$typed.'%'])
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    private function previewUrl($upload): ?string
    {
        return $upload && $upload->isPreviewable() ? $upload->temporaryUrl() : null;
    }

    /**
     * The parts of the page as the list shows them: what each is for, a line of what is in it now, and how much of the
     * completeness bar it would fill if it were done.
     *
     * @return array<string, array<string, mixed>>
     */
    private function partRows(array $completeness, ?Municipality $town, HostProfile $profile): array
    {
        $gain = [];

        foreach ($completeness['todo'] as $item => $_) {
            if ($part = ProfileParts::partOf($item)) {
                $gain[$part] = ($gain[$part] ?? 0) + HostCompleteness::ITEMS[$item][0];
            }
        }

        $summary = [
            'top' => trim($this->name.($this->handle !== '' ? ' · @'.$this->handle : '')),
            'about' => Str::limit($this->bio, 60) ?: null,
            'vibes' => implode(', ', $profile->vibeLabels()) ?: null,
            'why' => ($count = count($this->highlightLines())) ? $count.' '.Str::plural('reason', $count) : null,
            'links' => implode(', ', array_map('ucfirst', array_keys(array_filter($this->links)))) ?: null,
        ];

        return collect(ProfileParts::CATALOG)->map(fn (array $part, string $key) => $part + [
            'summary' => $summary[$key],
            'gain' => $gain[$key] ?? 0,
            'done' => ! isset($gain[$key]),
        ])->all();
    }

    public function render()
    {
        $user = Auth::user()->fresh('hostProfile');
        $town = ctype_digit($this->municipality_id) ? Municipality::find((int) $this->municipality_id) : null;
        $previewHost = $this->previewHost($user, $town);
        $completeness = HostCompleteness::score([
            'avatar' => filled($user->avatar) || $this->avatar,
            'cover' => filled($user->hostProfile?->cover_photo) || $this->cover,
            'tagline' => $this->tagline,
            'bio' => $this->bio,
            'location' => (string) $previewHost->hostProfile->baseLabel(),
            'vibes' => count($this->vibes),
            'highlights' => count($this->highlightLines()),
            'links' => count(array_filter($this->links)),
            'posts' => $user->posts()->count(),
        ]);
        $parts = $this->partRows($completeness, $town, $previewHost->hostProfile);
        $chosen = isset($parts[$this->open]);

        return view('livewire.host.profile', [
            'user' => $user,
            'palette' => Accents::PALETTE,
            'backdrops' => Backdrops::CATALOG,
            'vibeCatalog' => Vibes::CATALOG,
            'maxVibes' => Vibes::MAX,
            'previewHost' => $previewHost,
            // What joiners are held to, shown in the rail as a link to the Payments page.
            'paymentsReady' => (bool) $user->hostProfile?->payments_ready,
            'completeness' => $completeness,
            'parts' => $parts,
            // `open` is a property, so the view is given the part that is open under other names (see the trap in Trips\Index).
            'chosen' => $chosen,
            'current' => $chosen ? $this->open : array_key_first($parts),
            'dirty' => $this->isDirty(),
            'town' => $town,
            // where the host is based as the page will say it: the town, else what they typed before the list, else nothing
            'baseLabel' => $previewHost->hostProfile->baseLabel(),
            'baseResults' => $this->baseResults(),
            'lines' => $this->highlightLines(),
            'ideas' => HostHighlights::IDEAS,
            'photos' => [
                'avatar' => $this->previewUrl($this->avatar) ?? $user->avatar_url,
                'cover' => $this->previewUrl($this->cover) ?? $user->hostProfile?->cover_url,
                'initials' => $previewHost->initials,
            ],
        ])->layout('components.layouts.host', ['title' => 'joinr.ph · Profile']);
    }
}
