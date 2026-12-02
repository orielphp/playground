<?php

namespace App\Resources\Shop\RelationManagers;

use App\Http\Requests\Shop\StoreProductRequest;
use App\Http\Requests\Shop\UpdateProductRequest;
use App\Models\Shop\Brand;
use App\Resources\Shop\ProductResource;
use App\Support\UploadClaims;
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
        $owned = static::for($this->getOwnerRecord());

        return ProductResource::table($table)->aboveContent([])
            ->headerActions([$owned->createAction()])
            ->recordActions([$owned->deleteAction()])
            ->toolbarActions([$owned->deleteBulkAction()]);
    }

    #[Override]
    public static function handleRecordCreation(Model $parent, array $data): Model
    {
        return UploadClaims::save($data, ProductResource::UPLOADS, null, static fn (array $data): Model => parent::handleRecordCreation($parent, $data));
    }
}
