<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The create-option form's authority, a plain FormRequest: the modal submits through the shipped
 * form lifecycle, so a failure redirects back with the error bag and the modal stays open. The
 * `unique` rule makes a create-and-create-another loop that repeats a name fail on the second
 * submit, where the modal must keep the reader where they were.
 */
class CreateLabelRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:40', 'unique:labels,name'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'A label with that name already exists.',
        ];
    }
}
