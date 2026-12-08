<?php

namespace App\Support;

use App\Rules\PhMobile;
use Illuminate\Validation\Rule;

/**
 * What a joiner may keep on their account for bookings to fill in: a mobile number, a birthday and a gender, all optional.
 * Asked on the sign-up page and kept on the account page, so both read the same rules and save the same way.
 * Emergency contacts are not here: they are saved one by one on the account page (App\Models\EmergencyContact).
 */
class JoinerDetails
{
    /** The same four answers, in the same words, as the booking form's gender chips. */
    public const GENDERS = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other', 'undisclosed' => 'Rather not say'];

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'max:32', new PhMobile],
            'birthday' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['nullable', Rule::in(array_keys(self::GENDERS))],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'birthday.date' => 'Enter a real date.',
            'birthday.before' => 'A birthday has to be in the past.',
            'birthday.after' => 'That birthday looks like a typo. Check the year.',
            'gender.in' => 'Pick one of the choices shown.',
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return ['phone' => 'mobile number', 'birthday' => 'birthday', 'gender' => 'gender'];
    }

    /**
     * The validated fields as they are stored: blank means none, and a number is written the way a booking writes it.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, string|null>
     */
    public static function clean(array $validated): array
    {
        return [
            'phone' => PhoneNumber::normalise($validated['phone'] ?? '') ?: null,
            'birthday' => ($validated['birthday'] ?? '') ?: null,
            'gender' => ($validated['gender'] ?? '') ?: null,
        ];
    }
}
