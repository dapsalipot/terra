<?php

namespace App\Livewire\Admin;

use App\Models\PremiumVoucher;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Voucher links for the Premium tab: make a batch, copy the links, take back one that has not been used. Each link gives one account a
 * few months of Premium (see PremiumVoucher).
 */
class PremiumVouchers extends Component
{
    public int $count = 5;

    public string $label = '';

    public function mount(): void
    {
        $this->guard();
    }

    public function generate(): void
    {
        $this->guard();
        $this->validate(['count' => ['required', 'integer', 'min:1', 'max:50'], 'label' => ['nullable', 'string', 'max:80']]);

        for ($i = 0; $i < $this->count; $i++) {
            PremiumVoucher::mint($this->label, Auth::user());
        }

        $this->dispatch('notify', $this->count.' voucher '.($this->count === 1 ? 'link is' : 'links are').' ready.');
        $this->reset('label');
    }

    /** Only one nobody has claimed: a claimed voucher is a record of who has the year. */
    public function revoke(int $id): void
    {
        $this->guard();
        PremiumVoucher::whereKey($id)->whereNull('redeemed_by')->delete();
    }

    private function guard(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 404);
    }

    public function render()
    {
        $vouchers = PremiumVoucher::with('redeemer:id,name,email')->latest('id')->limit(100)->get();

        return view('livewire.admin.premium-vouchers', [
            'vouchers' => $vouchers,
            'unusedLinks' => $vouchers->reject->isClaimed()->map->url()->values()->all(),
        ]);
    }
}
