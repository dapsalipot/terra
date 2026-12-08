@props(['model', 'invalid' => false])
{{--
    A Philippine mobile number without the +63: the prefix is printed in the box and the joiner types the ten digits
    (917 123 4567). Whatever they type or paste is cleaned to those ten digits: a leading 0 or 63 is dropped (also while
    "+63" is typed one key at a time, since no mobile number starts with 6), letters are
    ignored, and nothing past ten digits stays. The Livewire property `$model` holds "+63" and the digits, or "" when empty,
    which App\Rules\PhMobile accepts and PhoneNumber::normalise() stores as 09xxxxxxxxx. Passed attributes (id, dusk,
    autocomplete) go to the input.
--}}
<div class="relative"
     x-data="{
        digits: '',
        take(raw) {
            let d = String(raw ?? '').replace(/\D/g, '');
            // A mobile number never starts with 6, so a leading 63 is the country code, typed key by key or pasted.
            if (d.startsWith('63')) d = d.slice(2);
            else if (d.startsWith('0')) d = d.slice(1);
            return d.slice(0, 10);
        },
        value() { return this.digits ? '+63' + this.digits : ''; },
        init() {
            this.digits = this.take($wire.$get(@js($model)));
            // A value that is our own echo (typed here, then sent back by the server) is left alone: re-reading it mid-typing would eat digits.
            $wire.$watch(@js($model), v => { if (v === this.value()) return; const d = this.take(v); if (d !== this.digits) this.digits = d; });
        },
        typed() {
            this.digits = this.take(this.digits);
            $wire.$set(@js($model), this.value(), false);
        },
        done() {
            $wire.$set(@js($model), this.value());
        },
     }">
    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-base font-medium text-ink/70" aria-hidden="true">+63</span>
    <input type="tel" inputmode="numeric" placeholder="917 123 4567"
           x-model="digits" x-on:input="typed()" x-on:change="done()" x-on:blur="done()"
           aria-label="Mobile number, after +63"
           {{ $attributes->merge(['autocomplete' => 'tel-national'])->class(['field !pl-12 tabular-nums', '!border-terra' => $invalid]) }} @if($invalid) aria-invalid="true" @endif>
</div>
