<?php

namespace App\Http\Requests\HR;

use App\Resources\HR\ExpenseResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the expense form, which is a wizard on create, so the page's operation is adopted first. */
class ExpenseRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return ExpenseResource::prepareForm(ExpenseResource::form(Form::make()->adoptRequestContext($this)));
    }
}
