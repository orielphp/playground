<?php

namespace App\Resources\Shop\RelationManagers;

use App\Http\Requests\Shop\StoreProductRequest;
use App\Http\Requests\Shop\UpdateProductRequest;
use App\Resources\Shop\ProductResource;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Override;

/** The demo's category products manager: the product resource's form and table, over the pivot. */
class CategoryProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = StoreProductRequest::class;

    protected static ?string $updateRequest = UpdateProductRequest::class;

    public function form(Form $form): Form
    {
        return ProductResource::form($form);
    }

    public function table(Table $table): Table
    {
        $owned = static::for($this->getOwnerRecord());

        return ProductResource::table($table)->aboveContent([])
            ->recordActions([$owned->deleteAction()])
            ->headerActions([$owned->createAction()])
            ->toolbarActions([$owned->deleteBulkAction()]);
    }

    #[Override]
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return ProductResource::claimImages($data);
    }
}
