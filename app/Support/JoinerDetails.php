<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * What a joiner may keep on their account for bookings to fill in: a gender and one emergency contact, all optional.
 * Asked on the sign-up page and kept on the account page, so both read the same rules and save the same way.
 */
class JoinerDetails
{
    /** The same four answers, in the same words, as the booking form's gender chips. */
    public const GENDERS = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other', 'undisclosed' => 'Rather not say'];

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'gender' => ['nullable', Rule::in(array_keys(self::GENDERS))],
            // A name with no number is not a contact, and a number with no name is a stranger's phone: both or neither.
            'emergency_contact_name' => ['nullable', 'string', 'max:120', 'required_with:emergency_contact_phone'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:32', 'regex:/^[\d\s()+.\-]+$/', 'required_with:emergency_contact_name'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'emergency_contact_name.required_with' => 'Add a name to go with that number.',
            'emergency_contact_phone.required_with' => 'Add a number to go with that name.',
            'emergency_contact_phone.regex' => 'Use digits only, like 0917 123 4567.',
        ];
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
            'gender' => ($validated['gender'] ?? '') ?: null,
            'emergency_contact_name' => trim($validated['emergency_contact_name'] ?? '') ?: null,
            'emergency_contact_phone' => PhoneNumber::normalise($validated['emergency_contact_phone'] ?? '') ?: null,
        ];
    }
}
