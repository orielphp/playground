<?php

namespace App\Http\Requests;

use App\Models\Team;
use App\Models\User;
use App\Pages\OrielReactivePage;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * The morph picker's two columns, validated by the schema that draws them: a record's key must be
 * one the chosen type offers. The type is a class name, so its whitelist is written here.
 */
class AssignTaskRequest extends SchemaFormRequest
{
    /** @var string */
    protected $redirectRoute = 'oriel-reactive';

    protected function schema(): Form
    {
        return OrielReactivePage::assignableForm();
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
