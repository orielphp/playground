<?php

namespace App\Http\Requests\Shop;

use App\Resources\Shop\CustomerResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the customer form, for both the store and the update route. */
class CustomerRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return CustomerResource::prepareForm(CustomerResource::form(Form::make()));
    }
}
