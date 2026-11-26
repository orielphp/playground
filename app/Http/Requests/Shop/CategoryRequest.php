<?php

namespace App\Http\Requests\Shop;

use App\Resources\Shop\CategoryResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the category form, for both the store and the update route. */
class CategoryRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return CategoryResource::prepareForm(CategoryResource::form(Form::make()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return ['description' => ['nullable', 'string', 'max:20000']];
    }
}
