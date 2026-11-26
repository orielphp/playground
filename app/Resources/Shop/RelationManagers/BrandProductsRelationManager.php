<?php

namespace App\Resources\Shop\RelationManagers;

use App\Http\Requests\Shop\StoreProductRequest;
use App\Http\Requests\Shop\UpdateProductRequest;
use App\Models\Shop\Brand;
use App\Resources\Shop\BrandResource;
use App\Resources\Shop\ProductResource;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Override;

/** The demo's brand products manager: the product resource's form and table, scoped to the brand. */
class BrandProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = StoreProductRequest::class;

    protected static ?string $updateRequest = UpdateProductRequest::class;

    public function form(Form $form): Form
    {
        return $form->schema(ProductResource::formSchema(withBrand: false));
    }

    public function table(Table $table): Table
    {
        return ProductResource::table($table)->aboveContent([]);
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Brand ? static::editableTable($parent) : static::getTable($parent);
    }

    public static function editableTable(Brand $parent): Table
    {
        $owned = static::for($parent, BrandResource::class);

        return $owned->getTable()
            ->headerActions([$owned->createAction()])
            ->recordActions([$owned->deleteAction()])
            ->toolbarActions([$owned->deleteBulkAction()]);
    }

    #[Override]
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return ProductResource::claimImages($data);
    }
}
