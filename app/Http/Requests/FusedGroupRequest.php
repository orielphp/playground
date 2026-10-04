<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FusedGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'city' => ['required', 'string', 'max:80'],
            'country' => ['nullable', 'in:lk,in'],
            'area' => ['nullable', 'string', 'max:80'],
            'zip' => ['nullable', 'digits:5'],
            'visit' => ['nullable', 'date'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ];
    }
}
