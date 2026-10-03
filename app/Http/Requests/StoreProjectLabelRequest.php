<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The create guard for ProjectLabelsRelationManager: a new label's own name, and the pivot `note`
 * that rides the project's attachment of it.
 */
class StoreProjectLabelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:40', 'unique:labels,name'],
            'note' => ['nullable', 'string', 'max:60'],
        ];
    }
}
