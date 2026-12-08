<?php

namespace App\Livewire\Host;

use App\Livewire\Concerns\EditsPoint;
use App\Models\Municipality;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * "Add a pickup point" / "Add a drop-off point" from inside the trip form: the saved point's form in a dialog, so a host does not
 * leave a half-written trip to make one. It saves into the same list the points page shows and tells the form, which chooses it.
 */
class PointDialog extends Component
{
    use EditsPoint;

    /** Which list this dialog adds to: 'pickup' or 'dropoff'. One of each sits in the trip form. */
    #[Locked]
    public string $kind = 'pickup';

    /** Whether the trip has a Philippine stop. Without one there is no town list to pick from, so none is asked for. */
    #[Reactive]
    public bool $philippine = true;

    protected function pointKind(): string
    {
        return $this->kind;
    }

    protected function asksForTown(): bool
    {
        return $this->philippine;
    }

    /** The "add new" row of the form's search: opens the dialog with what was typed as the name. */
    #[On('add-point')]
    public function start(string $kind, string $name = ''): void
    {
        if ($kind !== $this->kind) {
            return;
        }

        $this->cancel();
        $this->label = Str::limit(trim($name), 80, '');
        $this->open = true;
    }

    public function cancel(): void
    {
        $this->resetPointForm();
    }

    public function save(): void
    {
        $point = $this->savePoint();
        $this->cancel();

        $this->dispatch('point-saved', kind: $this->kind, id: $point->id);
        $this->dispatch('notify', ucfirst(MeetupPresets::WORDS[$this->kind]['one']).' saved to your list.');
    }

    public function render()
    {
        return view('livewire.host.point-dialog', [
            'words' => MeetupPresets::WORDS[$this->kind],
            'towns' => Municipality::townsOf($this->province),
        ]);
    }
}
