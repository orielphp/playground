<?php

namespace App\Resources\Shop\Pages;

use App\Models\Shop\ProductCategory;
use App\Resources\Shop\CategoryResource;
use App\Resources\Shop\RelationManagers\CategoryProductsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Region;

class EditCategory extends EditRecord
{
    /**
     * @return array<DeleteAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->action(CategoryResource::routeUrl('destroy', ['record' => $this->getRecord()])),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            Region::make(CategoryProductsRelationManager::getQueryStringIdentifier()),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        /** @var ProductCategory $category */
        $category = $this->getRecord();

        return [
            CategoryProductsRelationManager::getQueryStringIdentifier() => fn (): array => [CategoryProductsRelationManager::getDeclaredTable($category)],
        ];
    }
}
