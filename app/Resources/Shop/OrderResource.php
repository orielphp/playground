<?php

namespace App\Resources\Shop;

use App\Enums\CountryCode;
use App\Enums\OrderStatus;
use App\Http\Requests\Shop\OrderRequest;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Resources\Shop\Pages\CreateOrder;
use App\Resources\Shop\Pages\EditOrder;
use App\Resources\Shop\Pages\ListOrders;
use App\Support\RequestMemo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

/** The demo's Shop orders (`app/Filament/Resources/Shop/Orders`). */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $navigationIcon = 'shopping-bag';

    protected static ?string $navigationGroup = 'Shop';

    protected static ?int $navigationSort = 4;

    protected static ?string $storeRequest = OrderRequest::class;

    protected static ?string $updateRequest = OrderRequest::class;

    /** The demo's three pages: no view page. */
    public static function getPages(): array
    {
        return [...Arr::except(parent::getPages(), 'view'), 'index' => ListOrders::class, 'create' => CreateOrder::class, 'edit' => EditOrder::class];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) Order::query()->where('status', OrderStatus::New)->count();
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'customer.name'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Order $record */
        return ['Customer' => (string) $record->customer?->name];
    }

    /** @return Builder<covariant Model> */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('customer');
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    /** The demo's two step wizard on create, its order form with the timestamps aside on edit. */
    public static function form(Form $form): Form
    {
        if ($form->getOperation() === Operation::Create) {
            return $form->schema([
                Wizard::make()
                    ->label('Create order')
                    ->steps([
                        Step::make('Order Details')->schema([Section::make()->columns(2)->schema(static::detailsComponents())]),
                        Step::make('Order Items')->schema([Section::make()->schema([static::itemsRepeater()])]),
                    ]),
            ]);
        }

        return $form->schema([Grid::make(3)->schema([
            Stack::make()
                ->columnSpan(['lg' => 2])
                ->schema([
                    Section::make()->columns(2)->schema(static::detailsComponents()),
                    Section::make('Order items')
                        ->afterHeader([
                            Action::make('Reset')
                                ->key('reset')
                                ->modalHeading('Are you sure?')
                                ->modalDescription('All existing items will be removed from the order.')
                                ->requiresConfirmation()
                                ->color('danger')
                                ->action(fn (Set $set) => $set('items', [])),
                        ])
                        ->schema([static::itemsRepeater()]),
                ]),
            Section::make()
                ->columnSpan(['lg' => 1])
                ->schema([
                    TextEntry::make('created_at')->label('Order date')->state(fn (?Order $record): ?string => $record?->created_at?->diffForHumans()),
                    TextEntry::make('updated_at')->label('Last modified at')->state(fn (?Order $record): ?string => $record?->updated_at?->diffForHumans()),
                ]),
        ])]);
    }

    /** @return list<Component> */
    public static function detailsComponents(): array
    {
        return [
            TextInput::make('number')
                ->label('Number')
                ->default(fn (): string => 'OR-'.random_int(100000, 999999))
                ->disabled()
                ->dehydrated()
                ->required()
                ->maxLength(32)
                ->rules(fn (?Order $record): array => [Rule::unique('shop_orders', 'number')->ignore($record)]),
            Select::make('customer_id')
                ->label('Customer')
                ->relationship('customer', 'name')
                ->searchable()
                ->required()
                ->createOptionForm([
                    TextInput::make('name')->label('Name')->required()->maxLength(255),
                    TextInput::make('email')
                        ->label('Email address')
                        ->required()
                        ->email()
                        ->maxLength(255)
                        ->rules([Rule::unique('shop_customers', 'email')]),
                    TextInput::make('phone')->label('Phone')->maxLength(255),
                ])
                ->createOptionModalHeading('Create customer')
                ->optionModalSubmitActionLabel('Create customer')
                ->optionModalWidth(Width::Large),
            ToggleButtons::make('status')->label('Status')->inline()->options(OrderStatus::class)->required(),
            // The demo's AddressForm field: the order's one address, saved through its morph one.
            Grid::make(1)
                ->relationship('address')
                ->columnSpanFull()
                ->schema([
                    Grid::make()->schema([
                        Select::make('country')->label('Country')->options(CountryCode::class)->searchable(),
                    ]),
                    TextInput::make('street')->label('Street address')->maxLength(255),
                    Grid::make(3)->schema([
                        TextInput::make('city')->label('City')->maxLength(255),
                        TextInput::make('state')->label('State / Province')->maxLength(255),
                        TextInput::make('zip')->label('Zip / Postal code')->maxLength(255),
                    ]),
                ]),
            RichEditor::make('notes')->label('Notes')->columnSpanFull(),
        ];
    }

    public static function itemsRepeater(): Repeater
    {
        return Repeater::make('items')
            ->label('Order items')
            ->hiddenLabel()
            ->relationship('orderItems')
            ->table([
                TableColumn::make('Product'),
                TableColumn::make('Quantity')->width('100px'),
                TableColumn::make('Unit Price')->width('110px'),
            ])
            ->schema([
                Select::make('product_id')
                    ->label('Product')
                    ->options(fn (): array => static::productOptions())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (mixed $state, Set $set) => $set('unit_price', number_format((float) Product::query()->whereKey($state)->first()?->price, 2, '.', '')))
                    ->distinct()
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                    ->searchable(),
                TextInput::make('qty')
                    ->label('Quantity')
                    ->integer()
                    ->minValue(1)->maxValue(2147483647)
                    ->default(1)
                    ->required(),
                TextInput::make('unit_price')
                    ->label('Unit Price')
                    ->disabled()
                    ->dehydrated()
                    ->numeric()
                    ->minValue(0)->maxValue(99999999.99)
                    ->required(),
            ])
            ->extraItemActions([
                Action::make('Open product')
                    ->key('open_product')
                    ->icon('external-link')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Open product')
                    ->url(function (array $arguments, Repeater $component): ?string {
                        $product = $component->getItemStateSnapshot($arguments['item'])['product_id'];

                        return (is_int($product) || is_string($product)) && array_key_exists($product, static::productOptions()) ? ProductResource::getUrl('edit', ['record' => $product]) : null;
                    })
                    ->openUrlInNewTab(),
            ])
            ->orderColumn('sort')
            ->reorderable()
            ->defaultItems(1)
            ->required();
    }

    /**
     * Every product by name, read once a request: each order item's select and its open product link share it.
     *
     * @return array<int|string, string>
     */
    public static function productOptions(): array
    {
        return RequestMemo::remember(self::class.'::productOptions', fn (): array => Product::query()->orderBy('name')->pluck('name', 'id')->all());
    }

    public static function shipAction(): Action
    {
        $ship = Action::make('Ship')
            ->key('ship')
            ->icon('truck')
            ->color('success')
            ->visible(fn (?Order $record): bool => $record?->status === OrderStatus::Processing)
            ->slideOver()
            ->modalSubmitActionLabel('Ship')
            ->schema([
                Textarea::make('notes')->label('Shipping notes')->rows(3),
            ])
            ->before(static::authorizeUpdate(...))
            ->action(function (Order $record, array $data, array $arguments): void {
                $record->update(['status' => OrderStatus::Shipped, 'notes' => $data['notes'] ?? null]);

                Notification::make()->title(($arguments['notify'] ?? false) ? 'Order shipped & customer notified' : 'Order shipped')->success()->send();
            });

        return $ship->extraModalFooterActions([
            $ship->makeModalSubmitAction('ship_and_notify', arguments: ['notify' => true])
                ->label('Ship & notify customer')
                ->color('info'),
        ]);
    }

    /** What the playground's routes asked before the status actions became closures: the resource's `update`. */
    public static function authorizeUpdate(Order $record): void
    {
        static::authorizeMutation('update', $record);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable()->copyable()->weight('medium'),
                TextColumn::make('customer.name')->searchable()->sortable()->toggleable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('total_price')
                    ->money('USD')
                    ->alignEnd()
                    ->searchable()
                    ->sortable()
                    ->summarize(Sum::make()->money('USD')),
                TextColumn::make('shipping_price')
                    ->label('Shipping cost')
                    ->money('USD')
                    ->alignEnd()
                    ->searchable()
                    ->sortable()
                    ->toggleable()
                    ->summarize(Sum::make()->money('USD')),
                TextColumn::make('created_at')->label('Order date')->date()->sortable()->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->stackedOnMobile()
            ->paginationPageOptions([5, 10, 25, 50])
            ->filters([
                TrashedFilter::make(),
                Filter::make('created_at')
                    ->label('Order date')
                    ->schema([
                        DatePicker::make('created_from')->label('Created from')->placeholder(fn (): string => 'Dec 18, '.now()->subYear()->format('Y')),
                        DatePicker::make('created_until')->label('Created until')->placeholder(fn (): string => now()->format('M d, Y')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['created_from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                        ->when($data['created_until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        'created_from' => ($data['created_from'] ?? null) ? 'Order from '.CarbonImmutable::parse($data['created_from'])->toFormattedDateString() : null,
                        'created_until' => ($data['created_until'] ?? null) ? 'Order until '.CarbonImmutable::parse($data['created_until'])->toFormattedDateString() : null,
                    ])),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('Process')
                        ->key('process')
                        ->icon('refresh-cw')
                        ->color('warning')
                        ->visible(fn (?Order $record): bool => $record?->status === OrderStatus::New)
                        ->before(static::authorizeUpdate(...))
                        ->action(function (Order $record): void {
                            $record->update(['status' => OrderStatus::Processing]);

                            Notification::make()->title('Order is now processing')->success()->send();
                        }),
                    static::shipAction(),
                    Action::make('Deliver')
                        ->key('deliver')
                        ->icon('badge-check')
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (?Order $record): bool => $record?->status === OrderStatus::Shipped)
                        ->before(static::authorizeUpdate(...))
                        ->action(function (Order $record): void {
                            $record->update(['status' => OrderStatus::Delivered]);

                            Notification::make()->title('Order marked as delivered')->success()->send();
                        }),
                    Action::make('Edit')->key('edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
                    Action::make('Cancel')
                        ->key('cancel')
                        ->icon('circle-x')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (?Order $record): bool => ! in_array($record?->status, [OrderStatus::Delivered, OrderStatus::Cancelled], true))
                        ->disabled(fn (Order $record): bool => $record->status === OrderStatus::Shipped)
                        ->before(static::authorizeUpdate(...))
                        ->action(function (Order $record): void {
                            $record->update(['status' => OrderStatus::Cancelled]);

                            Notification::make()->title('Order cancelled')->danger()->send();
                        }),
                    static::deleteAction(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action(route('shop.orders.bulk-delete', absolute: false)),
            ])
            ->groups([
                Group::make('created_at')->label('Order date')->date('M j, Y')->collapsible(),
            ]);
    }
}
