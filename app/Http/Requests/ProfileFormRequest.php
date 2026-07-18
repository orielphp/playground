<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Real array and nested rules so the ADR-0027 D2 error paths are exercised
     * against a live server: a parent rule (skills max, interests array) emits a
     * parent key, and a wildcard rule (skills.* distinct) emits a dotted child
     * key (skills.1) that the renderer aggregates under the one field.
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
            'interests.*' => ['string', 'in:news,offers,research'],
            'skills' => ['array', 'max:5'],
            'skills.*' => ['string', 'distinct', 'max:30'],
            'metadata' => ['array'],
            'metadata.*' => ['string', 'max:50'],
        ];
    }
}
