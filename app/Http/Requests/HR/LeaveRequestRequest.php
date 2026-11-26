<?php

namespace App\Http\Requests\HR;

use App\Resources\HR\LeaveRequestResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the leave request form, whose Review section is drawn on edit only, so the page's operation is adopted first. */
class LeaveRequestRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return LeaveRequestResource::prepareForm(LeaveRequestResource::form(Form::make()->adoptRequestContext($this)));
    }
}
