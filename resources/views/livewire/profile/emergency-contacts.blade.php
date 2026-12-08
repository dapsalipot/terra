<?php

use App\Models\EmergencyContact;
use App\Rules\PhMobile;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    /** How many a joiner can keep: enough for family and a friend, not a phone book. */
    public const LIMIT = 5;

    public ?int $editing = null;
    public bool $showForm = false;
    public string $name = '';
    public string $phone = '';
    public string $relationship = '';

    public function with(): array
    {
        return ['contacts' => EmergencyContact::savedBy(Auth::user())];
    }

    public function add(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $contact = $this->mine($id);

        $this->resetForm();
        $this->editing = $contact->id;
        $this->name = $contact->name;
        $this->phone = $contact->phone;
        $this->relationship = (string) $contact->relationship;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', new PhMobile],
            'relationship' => ['nullable', 'string', 'max:40'],
        ], [
            'name.required' => 'Add their name.',
            'phone.required' => 'Add their mobile number.',
        ], [
            'name' => 'name', 'phone' => 'mobile number', 'relationship' => 'relationship',
        ]);

        $fields = [
            'name' => trim($data['name']),
            'phone' => PhoneNumber::normalise($data['phone']),
            'relationship' => trim($data['relationship'] ?? '') ?: null,
        ];

        if ($this->editing) {
            $this->mine($this->editing)->update($fields);
        } else {
            if (EmergencyContact::savedBy(Auth::user())->count() >= self::LIMIT) {
                $this->addError('name', 'You can save up to '.self::LIMIT.' contacts. Remove one to add another.');

                return;
            }

            EmergencyContact::create($fields + ['user_id' => Auth::id()]);
        }

        $this->resetForm();
        $this->dispatch('notify', 'Emergency contact saved.');
    }

    public function remove(int $id): void
    {
        $this->mine($id)->delete();

        $this->resetForm();
        $this->dispatch('notify', 'Emergency contact removed.');
    }

    private function mine(int $id): EmergencyContact
    {
        return EmergencyContact::where('user_id', Auth::id())->findOrFail($id);
    }

    private function resetForm(): void
    {
        $this->reset('editing', 'showForm', 'name', 'phone', 'relationship');
        $this->resetErrorBag();
    }
}; ?>

<div class="space-y-4" dusk="emergency-contacts">
    @if($contacts->isEmpty() && ! $showForm)
        <p class="text-sm text-ink/65">None saved yet. Add someone who is not on your trips and you would want called.</p>
    @endif

    @if($contacts->isNotEmpty())
        <ul class="divide-y divide-ink/10 rounded-xl border border-ink/10 bg-surface">
            @foreach($contacts as $contact)
                <li class="flex items-center gap-3 px-4 py-3" dusk="emergency-contact-{{ $contact->id }}">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold">{{ $contact->name }}@if($contact->relationship) <span class="font-normal text-ink/65">· {{ $contact->relationship }}</span>@endif</p>
                        <p class="text-sm tabular-nums text-ink/70">{{ $contact->phone }}</p>
                    </div>
                    <button type="button" wire:click="edit({{ $contact->id }})" class="min-h-[44px] rounded-lg px-3 text-sm font-semibold text-moss hover:bg-moss/8" aria-label="Edit {{ $contact->name }}">Edit</button>
                    <button type="button" wire:click="remove({{ $contact->id }})" wire:confirm="Remove {{ $contact->name }} from your saved contacts? Bookings you already made keep theirs."
                            class="min-h-[44px] rounded-lg px-3 text-sm font-semibold text-terra-deep hover:bg-terra/8" aria-label="Remove {{ $contact->name }}">Remove</button>
                </li>
            @endforeach
        </ul>
    @endif

    @if($showForm)
        <form wire:submit="save" class="space-y-3 rounded-xl border border-ink/10 bg-surface p-4" dusk="emergency-form">
            <p class="text-sm font-semibold">{{ $editing ? 'Edit contact' : 'New contact' }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="ec-name" class="field-label">Full name</label>
                    <input wire:model="name" id="ec-name" autocomplete="off" dusk="ec-name" class="field @error('name') !border-terra @enderror">
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>
                <div>
                    <label for="ec-phone" class="field-label">Mobile number</label>
                    <input wire:model="phone" id="ec-phone" type="tel" inputmode="tel" autocomplete="off" placeholder="+63 917 123 4567" dusk="ec-phone"
                           class="field @error('phone') !border-terra @enderror">
                    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                </div>
            </div>
            <div>
                <label for="ec-rel" class="field-label">Who they are to you <span class="font-normal text-ink/65">(optional)</span></label>
                <input wire:model="relationship" id="ec-rel" autocomplete="off" placeholder="Mother, partner, friend" dusk="ec-rel" class="field @error('relationship') !border-terra @enderror">
                <x-input-error :messages="$errors->get('relationship')" class="mt-2" />
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="con-btn con-btn-primary" dusk="ec-save" wire:loading.attr="disabled" wire:target="save">Save contact</button>
                <button type="button" wire:click="cancel" class="con-btn">Cancel</button>
            </div>
        </form>
    @elseif($contacts->count() < self::LIMIT)
        <button type="button" wire:click="add" class="con-btn" dusk="ec-add">Add a contact</button>
    @endif
</div>
