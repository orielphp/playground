<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The pivot-edit guard for CollaboratorsRelationManager. Also named as $storeRequest, since
 * RelationManager::routes() requires one and the create route is not demoed (a collaborator only
 * arrives through attach()).
 */
class UpdateCollaboratorRequest extends FormRequest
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
            'role' => ['nullable', 'in:editor,viewer,owner'],
        ];
    }
}
