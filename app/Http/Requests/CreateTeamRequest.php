<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The create-option form's authority, an ordinary FormRequest: a failure redirects back with the
 * error bag and the modal stays open. The correlation token is not validated: it is
 * underscore-prefixed plumbing, so validated() returns the author's fields alone and
 * Team::create() cannot be fed it.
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
