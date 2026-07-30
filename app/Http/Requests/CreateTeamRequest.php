<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The create-option form's own authority (ADR-0046). It is an ordinary
 * FormRequest, which is the point: a create-option modal submits through the
 * shipped form lifecycle, so a failure redirects back with the error bag and the
 * modal stays open exactly as any other modal form does.
 *
 * The correlation token is not validated here and never will be: it is request
 * plumbing under an underscore prefix, so validated() returns the author's
 * fields alone and Team::create() cannot be fed it by accident.
 */
class CreateTeamRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:60', 'unique:teams,name'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'A team with that name already exists.',
        ];
    }
}
