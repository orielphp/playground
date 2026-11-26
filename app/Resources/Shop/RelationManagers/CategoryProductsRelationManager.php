<?php

namespace App\Resources\Shop\RelationManagers;

use App\Http\Requests\Shop\StoreProductRequest;
use App\Http\Requests\Shop\UpdateProductRequest;
use App\Models\Shop\ProductCategory;
use App\Resources\Shop\CategoryResource;
use App\Resources\Shop\ProductResource;
use Illuminate\Database\Eloquent\Model;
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
        return ProductResource::table($table)->aboveContent([]);
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof ProductCategory ? static::editableTable($parent) : static::getTable($parent);
    }

    public static function editableTable(ProductCategory $parent): Table
    {
        $owned = static::for($parent, CategoryResource::class);

        return $owned->getTable()
            ->recordActions([$owned->deleteAction()])
            // shortcut: the demo puts Create in the header actions, but a manager gives its options route only to record and toolbar action modals, and this form's brand select searches; the options route reaching headerActions() unlocks the header placement.
            ->toolbarActions([$owned->createAction(), $owned->deleteBulkAction()]);
    }

    #[Override]
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return ProductResource::claimImages($data);
    }
}
