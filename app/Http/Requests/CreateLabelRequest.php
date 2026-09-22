<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The create-option form's authority for the ADR-0093 demo, and it is a plain
 * FormRequest for the reason ADR-0046's sibling is: the modal submits through
 * the shipped form lifecycle, so a failure redirects back with the error bag
 * and the modal stays open exactly as any other modal form does.
 *
 * The `unique` rule is what makes this demo worth clicking twice: a
 * create-and-create-another loop that happens to repeat a name is refused on the
 * second submit, and the modal has to keep the reader where they were rather
 * than closing on a create that did not happen.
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
