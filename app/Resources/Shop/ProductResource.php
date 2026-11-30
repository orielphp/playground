<?php

namespace App\Resources\Shop;

use App\Http\Requests\Shop\StoreProductRequest;
use App\Http\Requests\Shop\UpdateProductRequest;
use App\Models\Shop\Product;
use App\Resources\Shop\Pages\EditProduct;
use App\Resources\Shop\Pages\ListProducts;
use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\QueryBuilder\BooleanConstraint;
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;
use Oriel\Oriel\Schema\QueryBuilder\NumberConstraint;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;
use Oriel\Oriel\Uploads\Upload;

/** The demo's Shop products (`app/Filament/Resources/Shop/Products`). */
class ProductResource extends Resource
{
    public const string IMAGES_DIRECTORY = 'shop/products';

    protected static ?string $model = Product::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'zap';

    protected static ?string $navigationGroup = 'Shop';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationBadgeTooltip = 'Below safety stock';

    protected static ?string $storeRequest = StoreProductRequest::class;

    protected static ?string $updateRequest = UpdateProductRequest::class;

    /** The demo's three pages: no view page. */
    public static function getPages(): array
    {
        return [...Arr::except(parent::getPages(), 'view'), 'index' => ListProducts::class, 'edit' => EditProduct::class];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::lowStockCount();
    }

    /** The products below their safety stock, counted once a request for the badge and the list's callout. */
    public static function lowStockCount(): int
    {
        return RequestMemo::remember(self::class.'::lowStock', fn (): int => Product::query()->whereColumn('qty', '<', 'security_stock')->count());
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'sku', 'brand.name'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Product $record */
        return $record->brand === null ? [] : ['Brand' => $record->brand->name];
    }

    /** @return Builder<covariant Model> */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('brand');
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::formSchema());
    }

    /**
     * The fields, shared with the brand and category product managers. The brand manager leaves the
     * brand out: its relationship sets it.
     *
     * @return list<Grid>
     */
    public static function formSchema(bool $withBrand = true): array
    {
        return [Grid::make(3)->schema([
            Stack::make()
                ->columnSpan(['lg' => 2])
                ->schema([
                    Section::make()
                        ->columns(2)
                        ->schema([
                            TextInput::make('name')->label('Name')
                                ->required()
                                ->maxLength(255)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (?string $operation, ?string $state, Set $set): void {
                                    if ($operation !== 'create') {
                                        return;
                                    }

                                    $set('slug', Str::slug($state ?? ''));
                                }),
                            TextInput::make('slug')->label('Slug')
                                ->disabled()
                                ->dehydrated()
                                ->required()
                                ->maxLength(255)
                                ->unique(Product::class, 'slug', ignoreRecord: true),
                            static::richEditor('description')->label('Description')->columnSpanFull(),
                        ]),
                    Section::make('Images')
                        ->collapsible()
                        ->schema([static::imagesField()]),
                    Section::make('Pricing')
                        ->columns(2)
                        ->schema([
                            self::money('price')->label('Price')->required(),
                            self::money('old_price')->label('Compare at price')->required(),
                            self::money('cost')
                                ->label('Cost per item')
                                ->helperText('Customers won\'t see this price.')
                                ->required(),
                        ]),
                    Section::make('Inventory')
                        ->columns(2)
                        ->schema([
                            TextInput::make('sku')
                                ->label('SKU (Stock Keeping Unit)')
                                ->maxLength(255)
                                ->required()
                                ->unique(Product::class, 'sku', ignoreRecord: true),
                            TextInput::make('barcode')
                                ->label('Barcode (ISBN, UPC, GTIN, etc.)')
                                ->maxLength(255)
                                ->required()
                                ->unique(Product::class, 'barcode', ignoreRecord: true),
                            TextInput::make('qty')->label('Quantity')->numeric()->integer()->minValue(0)->required(),
                            TextInput::make('security_stock')->label('Security stock')
                                ->helperText('The minimum quantity to keep before a low-stock warning is shown.')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->required(),
                        ]),
                    Section::make('Shipping')
                        ->columns(2)
                        ->schema([
                            Checkbox::make('backorder')->label('Allow purchases when out of stock'),
                            Checkbox::make('requires_shipping')->label('This product will be shipped'),
                            // The demo's `type`, `*_value` and `*_unit` columns, which its form never shows: kept on purpose, as the Currency prices are (docs/differences-from-the-demo.md).
                            Radio::make('type')
                                ->label('Product type')
                                ->options(['deliverable' => 'Deliverable', 'downloadable' => 'Downloadable'])
                                ->default('deliverable')
                                ->inline()
                                ->columnSpanFull(),
                            self::dimension('weight', 'Weight', ['kg' => 'kg', 'g' => 'g', 'lb' => 'lb']),
                            self::dimension('volume', 'Volume', ['l' => 'l', 'ml' => 'ml']),
                            self::dimension('height', 'Height', ['cm' => 'cm', 'm' => 'm', 'in' => 'in']),
                            self::dimension('width', 'Width', ['cm' => 'cm', 'm' => 'm', 'in' => 'in']),
                            self::dimension('depth', 'Depth', ['cm' => 'cm', 'm' => 'm', 'in' => 'in']),
                        ]),
                ]),
            Stack::make()
                ->columnSpan(['lg' => 1])
                ->schema([
                    Section::make('Status')->schema([
                        Toggle::make('is_visible')
                            ->label('Visibility')
                            ->helperText('Controls whether this product appears in sales channels.')
                            ->default(true),
                        DatePicker::make('published_at')
                            ->label('Publishing date')
                            ->default(fn (): string => now()->toDateString())
                            ->required(),
                    ]),
                    Section::make('Associations')->schema([
                        ...($withBrand ? [Select::make('brand_id')->label('Brand')->relationship('brand', 'name')->searchable()] : []),
                        Select::make('productCategories')
                            ->label('Product categories')
                            ->relationship('productCategories', 'name')
                            ->multiple()
                            ->required(),
                    ]),
                ]),
        ])];
    }

    /** v5's default toolbar, Attach files in it, storing through the products' attachments route (a public attachment leaves the private `local` disk for `public`, as in v5). */
    public static function richEditor(string $name): RichEditor
    {
        return RichEditor::make($name)
            ->fileAttachmentsUsing('/shop/products/attachments')
            ->fileAttachmentsDirectory('shop/attachments');
    }

    /** Shared with the upload route, so the endpoint validates what the field declares. */
    public static function imagesField(): FileUpload
    {
        return FileUpload::make('images')
            ->hiddenLabel()
            ->label('Images')
            ->uploadUrl(fn (): string => route('shop.products.images', absolute: false))
            ->disk('public')
            ->multiple()
            ->maxFiles(5)
            ->reorderable()
            ->acceptedFileTypes(['image/jpeg'])
            ->panelLayout('grid');
    }

    /**
     * Claims each new token into the public disk; a retained token returns the path it already had.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function claimImages(array $data): array
    {
        if (array_key_exists('images', $data)) {
            $data['images'] = array_map(
                static fn (string $token): string => Upload::claim($token, 'images', 'public', self::IMAGES_DIRECTORY),
                array_values(array_filter((array) $data['images'], 'is_string')),
            );
        }

        return $data;
    }

    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return static::claimImages($data);
    }

    public static function mutateFormDataBeforeSave(array $data): array
    {
        return static::claimImages($data);
    }

    private static function money(string $name): Currency
    {
        return Currency::make($name)->decimalPlaces(2)->rules(['regex:/^\d{1,6}(\.\d{0,2})?$/']);
    }

    /** @param  non-empty-array<string, string>  $units */
    private static function dimension(string $name, string $label, array $units): FusedGroup
    {
        return FusedGroup::make([
            TextInput::make("{$name}_value")->label("{$label} value")->numeric()->minValue(0)->columnSpan(['md' => 2]),
            Select::make("{$name}_unit")->label("{$label} unit")->options($units)->default(array_key_first($units)),
        ])
            ->label($label)
            ->columns(['md' => 3]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('images')
                    ->label('Image')
                    ->disk('public')
                    ->state(fn (Product $record): ?string => $record->images[0] ?? null)
                    ->alt(fn (Product $record): string => "Edit {$record->name}"),
                TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                TextColumn::make('brand.name')->searchable()->sortable()->toggleable(),
                IconColumn::make('is_visible')->label('Visibility')->sortable()->toggleable(),
                TextColumn::make('price')->money('USD')->alignEnd()->searchable()->sortable(),
                TextColumn::make('sku')->label('SKU')->searchable()->sortable()->copyable()->toggleable(),
                TextColumn::make('qty')->label('Quantity')->numeric()->alignEnd()->searchable()->sortable()->toggleable(),
                TextColumn::make('security_stock')->numeric()->alignEnd()->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('published_at')->label('Publishing date')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                QueryBuilder::make()
                    ->constraints([
                        TextConstraint::make('name'),
                        TextConstraint::make('slug'),
                        TextConstraint::make('sku')->label('SKU (Stock Keeping Unit)'),
                        TextConstraint::make('barcode')->label('Barcode (ISBN, UPC, GTIN, etc.)'),
                        TextConstraint::make('description'),
                        NumberConstraint::make('old_price')->label('Compare at price')->icon('dollar-sign'),
                        NumberConstraint::make('price')->icon('dollar-sign'),
                        NumberConstraint::make('cost')->label('Cost per item')->icon('dollar-sign'),
                        NumberConstraint::make('qty')->label('Quantity'),
                        NumberConstraint::make('security_stock'),
                        BooleanConstraint::make('is_visible')->label('Visibility'),
                        BooleanConstraint::make('featured'),
                        BooleanConstraint::make('backorder'),
                        BooleanConstraint::make('requires_shipping')->icon('truck'),
                        DateConstraint::make('published_at')->label('Publishing date'),
                    ])
                    ->constraintPickerColumns(2),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->defaultSort('name')
            ->paginationPageOptions([5, 10, 25, 50])
            ->stackedOnMobile()
            ->aboveContent([
                Callout::make()
                    ->heading(fn (): string => trans_choice('One product is below its safety stock.|:count products are below their safety stock.', $count = static::lowStockCount(), ['count' => $count]))
                    ->description('Restock them with Adjust stock in each row\'s menu.')
                    ->warning()
                    ->visible(fn (): bool => static::lowStockCount() > 0),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('Edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
                    Action::make('Toggle visibility')
                        ->key('toggle_visibility')
                        ->icon(fn (Product $record): string => $record->is_visible ? 'eye-off' : 'eye')
                        ->label(fn (Product $record): string => $record->is_visible ? 'Hide' : 'Show')
                        ->color('gray')
                        ->before(fn (Product $record) => static::authorizeMutation('update', $record))
                        ->action(fn (Product $record) => $record->update(['is_visible' => ! $record->is_visible])),
                    Action::make('Adjust price')
                        ->key('adjust_price')
                        ->icon('dollar-sign')
                        ->color('warning')
                        ->modalWidth(Width::Medium)
                        ->modalSubmitActionLabel('Save')
                        ->modalIcon('dollar-sign')
                        ->modalIconColor('warning')
                        ->fillForm(fn (Product $record): array => [
                            'price' => $record->price,
                            'old_price' => $record->old_price,
                        ])
                        ->schema([
                            self::money('price')->label('Price')->required(),
                            self::money('old_price')->label('Compare at price'),
                        ])
                        ->before(fn (Product $record) => static::authorizeMutation('update', $record))
                        ->action(fn (Product $record, array $data) => $record->update($data)),
                    Action::make('Adjust stock')
                        ->key('adjust_stock')
                        ->icon('box')
                        ->color('info')
                        ->modalWidth(Width::Medium)
                        ->modalSubmitActionLabel('Save')
                        ->fillForm(fn (Product $record): array => [
                            'qty' => $record->qty,
                        ])
                        ->schema([
                            // The demo accepts a negative quantity; the column is unsigned.
                            TextInput::make('qty')->label('Quantity')->numeric()->integer()->minValue(0)->required(),
                        ])
                        ->before(fn (Product $record) => static::authorizeMutation('update', $record))
                        ->action(fn (Product $record, array $data) => $record->update($data)),
                    DeleteAction::make(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                BulkAction::make('Toggle visibility')
                    ->key('toggle_visibility')
                    ->icon('eye')
                    ->color('gray')
                    ->action(function (Collection $records, array $data): void {
                        $records->each(fn (Model $record) => static::authorizeMutation('update', $record));
                        $records->each(fn (Model $record) => $record->update(['is_visible' => (bool) $data['is_visible']]));
                    })
                    ->schema([
                        ToggleButtons::make('is_visible')
                            ->label('Visibility')
                            ->options(['1' => 'Visible', '0' => 'Hidden'])
                            ->inline()
                            ->required(),
                    ])
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ]);
    }
}
