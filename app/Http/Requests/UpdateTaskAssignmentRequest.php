<?php

namespace App\Http\Requests;

use App\Models\Team;
use App\Models\User;
use App\Resources\TaskResource;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * The schema derives the record key's rule from the chosen type: a person's key must be a user
 * the type's query returns, a team's one of the embedded teams. The type column is a class name
 * the picker offers from a fixed list, so its whitelist is written here.
 */
class UpdateTaskAssignmentRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return TaskResource::prepareForm(TaskResource::form(Form::make()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [
            'assignable_type' => ['nullable', Rule::in([User::class, Team::class])],
        ];
    }
}
