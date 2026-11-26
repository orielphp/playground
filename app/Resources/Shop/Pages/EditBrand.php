<?php

namespace App\Resources\Shop\Pages;

use App\Models\Shop\Brand;
use App\Resources\Shop\BrandResource;
use App\Resources\Shop\RelationManagers\BrandAddressesRelationManager;
use App\Resources\Shop\RelationManagers\BrandProductsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Region;

class EditBrand extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('Visit website')
                ->icon('external-link')
                ->color('gray')
                ->tooltip('Open brand website')
                ->url((string) $this->brand()->website)
                ->openUrlInNewTab()
                ->hidden(blank($this->brand()->website)),
            DeleteAction::make()->action(BrandResource::routeUrl('destroy', ['record' => $this->brand()])),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            Region::make(BrandProductsRelationManager::getQueryStringIdentifier()),
            Region::make(BrandAddressesRelationManager::getQueryStringIdentifier()),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            BrandProductsRelationManager::getQueryStringIdentifier() => fn (): array => [BrandProductsRelationManager::getDeclaredTable($this->brand())],
            BrandAddressesRelationManager::getQueryStringIdentifier() => fn (): array => [BrandAddressesRelationManager::getDeclaredTable($this->brand())],
        ];
    }

    private function brand(): Brand
    {
        /** @var Brand $brand */
        $brand = $this->getRecord();

        return $brand;
    }
}
