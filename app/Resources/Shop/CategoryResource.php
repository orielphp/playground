<?php

namespace App\Resources\Shop;

use App\Http\Requests\Shop\CategoryRequest;
use App\Imports\Shop\CategoryImporter;
use App\Models\Shop\ProductCategory;
use App\Resources\Shop\Pages\EditCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Entries\TextEntry;

/** The demo's Shop categories (`app/Filament/Resources/Shop/Categories`), over `ProductCategory`. */
class CategoryResource extends Resource
{
    protected static ?string $model = ProductCategory::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'tag';

    protected static ?string $navigationGroup = 'Shop';

    protected static ?int $navigationSort = 7;

    protected static ?string $storeRequest = CategoryRequest::class;

    protected static ?string $updateRequest = CategoryRequest::class;

    /** The demo's three pages: no view page. */
    public static function getPages(): array
    {
        return [...Arr::except(parent::getPages(), 'view'), 'edit' => EditCategory::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([Grid::make(3)->schema([
            Section::make()
                ->columnSpan(fn (?ProductCategory $record): array => ['lg' => $record === null ? 3 : 2])
                ->schema([
                    Grid::make()->schema([
                        TextInput::make('name')->label('Name')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $operation, mixed $state, Set $set) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                        TextInput::make('slug')->label('Slug')
                            ->disabled()
                            ->dehydrated()
                            ->required()
                            ->maxLength(255)
                            ->rules(fn (?ProductCategory $record): array => [Rule::unique('shop_product_categories', 'slug')->ignore($record)]),
                    ]),
                    Select::make('parent_id')
                        ->label('Parent')
                        ->relationship('parent', 'name', fn (Builder $query): Builder => $query->whereNull('parent_id'), ignoreRecord: true)
                        ->searchable()
                        ->placeholder('Select parent category'),
                    Toggle::make('is_visible')->label('Visibility')->default(true),
                    // Not in the demo's form: the seeded colour that tints this category's product images.
                    ColorPicker::make('color')->label('Colour'),
                    RichEditor::make('description')->label('Description'),
                ]),
            Section::make()
                ->columnSpan(['lg' => 1])
                ->hiddenOn('create')
                ->schema([
                    TextEntry::make('created_at')->state(fn (?ProductCategory $record): ?string => $record?->created_at?->diffForHumans()),
                    TextEntry::make('updated_at')->label('Last modified at')->state(fn (?ProductCategory $record): ?string => $record?->updated_at?->diffForHumans()),
                ]),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                TextColumn::make('parent.name')->searchable()->sortable()->toggleable(),
                IconColumn::make('is_visible')->label('Visibility')->sortable(),
                TextColumn::make('updated_at')->label('Last modified at')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            // The demo's ListCategories header action. An import submits through the list table's own route, so it sits in the table's header.
            ->headerActions([
                ImportAction::make()->importer(CategoryImporter::class),
            ])
            ->recordActions([
                // shortcut: the demo draws one link whose label follows the record (Hide, Show), Oriel resolves row action chrome once per table, per-record action label unlocks it.
                Action::make('Hide')
                    ->key('hide')
                    ->link()
                    ->icon('eye')
                    ->color('gray')
                    ->action('/shop/categories/{key}/visibility')
                    ->visible(fn (?ProductCategory $record): bool => (bool) $record?->is_visible),
                Action::make('Show')
                    ->key('show')
                    ->link()
                    ->icon('eye')
                    ->color('gray')
                    ->action('/shop/categories/{key}/visibility')
                    ->hidden(fn (?ProductCategory $record): bool => (bool) $record?->is_visible),
                Action::make('Edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action(route('shop.categories.bulk-delete', absolute: false)),
            ]);
    }
}
