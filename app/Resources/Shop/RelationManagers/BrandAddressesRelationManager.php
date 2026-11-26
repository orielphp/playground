<?php

namespace App\Resources\Shop\RelationManagers;

use App\Enums\CountryCode;
use App\Http\Requests\Shop\AddressRequest;
use App\Models\Shop\Brand;
use App\Resources\Shop\BrandResource;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Override;

/** The demo's brand addresses manager, over the morph to many shared with customers. */
class BrandAddressesRelationManager extends RelationManager
{
    protected static string $relationship = 'addresses';

    protected static ?string $recordTitleAttribute = 'full_address';

    protected static ?string $storeRequest = AddressRequest::class;

    protected static ?string $updateRequest = AddressRequest::class;

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('street')->label('Street'),
            TextInput::make('zip')->label('Zip'),
            TextInput::make('city')->label('City'),
            TextInput::make('state')->label('State'),
            Select::make('country')->label('Country')->options(CountryCode::class)->searchable(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('street')->weight('medium'),
                TextColumn::make('zip'),
                TextColumn::make('city'),
                TextColumn::make('country'),
            ])
            ->defaultSort('city')
            ->stackedOnMobile();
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
            ->headerActions([$owned->attachAction(), $owned->createAction()])
            ->recordActions([$owned->editAction(), $owned->detachAction(), $owned->deleteAction()])
            ->toolbarActions([$owned->detachBulkAction(), $owned->deleteBulkAction()]);
    }
}
