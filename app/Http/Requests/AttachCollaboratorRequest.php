<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The ADR-0047 attach guard for CollaboratorsRelationManager. `recordId` is
 * core's own envelope field (validated inline by the attach route); this
 * validates only the author's pivot field, `role`.
 */
class AttachCollaboratorRequest extends FormRequest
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
