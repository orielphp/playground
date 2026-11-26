<?php

namespace App\Http\Requests\Shop;

use App\Resources\Shop\ProductResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Uploads\Rules\SignedUpload;

/** Composed from the product form; also guards the brand and category product managers' create. */
class StoreProductRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return ProductResource::prepareForm(ProductResource::form(Form::make()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:20000'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => [new SignedUpload],
        ];
    }
}
