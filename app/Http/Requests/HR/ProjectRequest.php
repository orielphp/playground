<?php

namespace App\Http\Requests\HR;

use App\Resources\HR\ProjectResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the project form. */
class ProjectRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return ProjectResource::prepareForm(ProjectResource::form(Form::make()->adoptRequestContext($this)));
    }
}
