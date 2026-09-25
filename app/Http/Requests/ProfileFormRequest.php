<?php

namespace App\Http\Requests;

use App\Rules\PostalAddress;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Real array and nested rules, so the error paths run against a live server: a parent rule
     * (skills max, interests array) emits a parent key, and a wildcard rule (skills.* distinct)
     * emits a dotted child key (skills.1) the renderer aggregates under the field.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'birthday' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2025-12-31'],
            'reminder' => ['nullable', 'date_format:Y-m-d'],
            'contact_preference' => ['required', 'in:email,phone,none'],
            'interests' => ['array'],
            // The beta rule lets a checkbox list fail on a child key at all: every other value is
            // one of the five options, so `in:` alone fails only on a tampered request. It is a
            // real rule rather than a hook: an invite-only programme cannot be joined by someone
            // who asked never to be contacted.
            'interests.*' => ['string', 'in:news,offers,research,events,beta', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === 'beta' && $this->input('contact_preference') === 'none') {
                    $fail('The beta programme needs a contact preference we can reach you on.');
                }
            }],
            // The locked key-value: the keys are the application's, so the rule names them,
            // enforcing here what editableKeys(false) claims on the client.
            'limits' => ['array'],
            'limits.seats' => ['nullable', 'numeric'],
            'limits.projects' => ['nullable', 'numeric'],
            'skills' => ['array', 'max:5'],
            'skills.*' => ['string', 'distinct', 'max:30'],
            'metadata' => ['array'],
            'metadata.*' => ['string', 'max:50'],
            // The application-owned field's rules are ordinary FormRequest rules: the field
            // composes its own `required()`/`rules()` into the schema walk, and this request still
            // wins, as for a core field. `address` carries the whole-value rule, arriving under
            // the field's own key; `address.postcode` a per-part one, arriving under a dotted
            // child key. The field displays both.
            'address' => ['array', new PostalAddress],
            'address.street' => ['nullable', 'string', 'max:120'],
            'address.city' => ['nullable', 'string', 'max:60'],
            'address.postcode' => ['nullable', 'string', 'max:10'],
            'address.country' => ['nullable', 'string', 'in:LK,NZ,AU,GB'],
        ];
    }
}
