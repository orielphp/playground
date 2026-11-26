<?php

namespace App\Http\Requests\HR;

use App\Resources\HR\EmployeeResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the employee form, for both the store and the update route. */
class EmployeeRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return EmployeeResource::prepareForm(EmployeeResource::form(Form::make()));
    }
}
