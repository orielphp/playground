<?php

namespace App\Http\Requests\HR;

use App\Resources\HR\TimesheetResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the timesheet form, so a task is accepted only from the posted project's tasks. */
class TimesheetRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return TimesheetResource::prepareForm(TimesheetResource::form(Form::make()->adoptRequestContext($this)));
    }
}
