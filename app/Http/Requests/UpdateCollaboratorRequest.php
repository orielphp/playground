<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The ADR-0047 pivot-edit guard for CollaboratorsRelationManager. The
 * RelationManager base also names this class $storeRequest, since
 * RelationManager::routes() requires one and the manager's create route is
 * not demoed here (a collaborator only ever arrives through attach()).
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
