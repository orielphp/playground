<?php

namespace App\Resources\Shop;

use App\Http\Requests\Shop\BrandRequest;
use App\Models\Shop\Brand;
use App\Resources\Shop\Pages\EditBrand;
use App\Resources\Shop\Pages\ListBrands;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Entries\TextEntry;

/** The demo's Shop brands (`app/Filament/Resources/Shop/Brands`). */
class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'bookmark';

    protected static ?string $navigationGroup = 'Shop';

    protected static ?int $navigationSort = 6;

    protected static ?string $storeRequest = BrandRequest::class;

    protected static ?string $updateRequest = BrandRequest::class;

    /** The demo's three pages: no view page. */
    public static function getPages(): array
    {
        return [...Arr::except(parent::getPages(), 'view'), 'index' => ListBrands::class, 'edit' => EditBrand::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([Grid::make(3)->schema([
            Section::make()
                ->columnSpan(fn (?Brand $record): array => ['lg' => $record === null ? 3 : 2])
                ->schema([
                    Grid::make()->schema([
                        TextInput::make('name')->label('Name')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $operation, ?string $state, Set $set) => $operation === 'create' ? $set('slug', Str::slug($state ?? '')) : null),
                        TextInput::make('slug')->label('Slug')
                            ->disabled()
                            ->dehydrated()
                            ->required()
                            ->maxLength(255)
                            ->rules(fn (?Brand $record): array => [Rule::unique('shop_brands', 'slug')->ignore($record)]),
                    ]),
                    TextInput::make('website')->label('Website')->required()->maxLength(255)->url(),
                    Toggle::make('is_visible')->label('Visibility')->default(true),
                    RichEditor::make('description')->label('Description'),
                ]),
            Section::make()
                ->columnSpan(['lg' => 1])
                ->hiddenOn('create')
                ->schema([
                    TextEntry::make('created_at')->state(fn (?Brand $record): ?string => $record?->created_at?->diffForHumans()),
                    TextEntry::make('updated_at')->label('Last modified at')->state(fn (?Brand $record): ?string => $record?->updated_at?->diffForHumans()),
                ]),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                TextColumn::make('website')->searchable()->sortable()->toggleable(),
                IconColumn::make('is_visible')->label('Visibility')->sortable(),
                TextColumn::make('updated_at')->label('Last modified at')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            // The demo's defaultSort('sort') names an undrawn column, so the base query carries it (Oriel's documented way).
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderBy('sort'))
            ->reorderable('sort')
            ->reorderUsing(route('shop.brands.reorder', absolute: false))
            ->recordActions([
                Action::make('Visit website')
                    ->key('visit_website')
                    ->icon('external-link')
                    ->color('gray')
                    ->tooltip('Open brand website')
                    ->url(fn (?Brand $record): string => (string) $record?->website)
                    ->openUrlInNewTab()
                    ->hidden(fn (?Brand $record): bool => blank($record?->website)),
                Action::make('Toggle visibility')
                    ->key('toggle_visibility')
                    ->icon(fn (Brand $record): string => $record->is_visible ? 'eye-off' : 'eye')
                    ->color('gray')
                    ->tooltip(fn (Brand $record): string => $record->is_visible ? 'Hide brand' : 'Show brand')
                    ->before(fn (Brand $record) => static::authorizeMutation('update', $record))
                    ->action(fn (Brand $record) => $record->update(['is_visible' => ! $record->is_visible])),
                Action::make('Edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action(route('shop.brands.bulk-delete', absolute: false)),
            ]);
    }
}
