<?php

namespace App\Resources\Shop\Pages;

use App\Models\Shop\Product;
use App\Resources\Shop\ProductResource;
use App\Resources\Shop\RelationManagers\ProductCommentsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Region;

class EditProduct extends EditRecord
{
    /**
     * @return array<DeleteAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->action(ProductResource::routeUrl('destroy', ['record' => $this->getRecord()])),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            Region::make(ProductCommentsRelationManager::getQueryStringIdentifier()),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        /** @var Product $product */
        $product = $this->getRecord();

        return [
            ProductCommentsRelationManager::getQueryStringIdentifier() => fn (): array => [
                ProductCommentsRelationManager::getDeclaredTable($product),
            ],
        ];
    }
}
