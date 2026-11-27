<?php

namespace App\Http\Requests\HR;

use App\Resources\HR\TaskResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the task form, so Completed at is validated only while the posted status is Completed. */
class TaskRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return TaskResource::prepareForm(TaskResource::form(Form::make()->adoptRequestContext($this)));
    }
}
