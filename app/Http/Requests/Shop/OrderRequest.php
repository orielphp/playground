<?php

namespace App\Http\Requests\Shop;

use App\Resources\Shop\OrderResource;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the order form, which is a wizard on create, so the page's operation is adopted first. */
class OrderRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return OrderResource::prepareForm(OrderResource::form(Form::make()->adoptRequestContext($this)));
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:20000'],
            'items.*.product_id' => ['required', 'integer', 'exists:shop_products,id', 'distinct'],
        ];
    }
}
