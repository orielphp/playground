<?php

namespace App\Http\Requests\Shop;

use App\Resources\Shop\BrandResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the brand form, for both the store and the update route. */
class BrandRequest extends SchemaFormRequest
{
    protected function schema(): Form
    {
        return BrandResource::prepareForm(BrandResource::form(Form::make()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return ['description' => ['nullable', 'string', 'max:20000']];
    }
}
