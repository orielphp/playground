<?php

namespace App\Resources\Shop;

use App\Http\Requests\Shop\CustomerRequest;
use App\Models\Shop\Customer;
use App\Resources\Shop\Pages\EditCustomer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

/** The demo's Shop customers (`app/Filament/Resources/Shop/Customers`). */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'users';

    protected static ?string $navigationGroup = 'Shop';

    protected static ?int $navigationSort = 5;

    protected static ?string $storeRequest = CustomerRequest::class;

    protected static ?string $updateRequest = CustomerRequest::class;

    /** The demo's three pages: no view page. */
    public static function getPages(): array
    {
        return [...Arr::except(parent::getPages(), 'view'), 'edit' => EditCustomer::class];
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([Grid::make(3)->schema([
            Section::make()
                ->columns(2)
                ->columnSpan(fn (?Customer $record): array => ['lg' => $record === null ? 3 : 2])
                ->schema([
                    TextInput::make('name')->label('Name')->maxLength(255)->required(),
                    TextInput::make('email')
                        ->label('Email address')
                        ->required()
                        ->email()
                        ->maxLength(255)
                        ->unique(Customer::class, 'email', ignoreRecord: true),
                    TextInput::make('phone')->label('Phone')->maxLength(255),
                    DatePicker::make('birthday')->label('Birthday')->maxDate(fn (): string => now()->toDateString()),
                ]),
            Section::make()
                ->columnSpan(['lg' => 1])
                ->hiddenOn('create')
                ->schema([
                    TextEntry::make('created_at')->state(fn (?Customer $record): ?string => $record?->created_at?->diffForHumans()),
                    TextEntry::make('updated_at')->label('Last modified at')->state(fn (?Customer $record): ?string => $record?->updated_at?->diffForHumans()),
                ]),
        ])]);
    }

    /** The demo's send_email action, on the row and in the edit header; the demo sends nothing either. */
    public static function sendEmailAction(): Action
    {
        return Action::make('Send email')
            ->key('send_email')
            ->icon('mail')
            ->color('info')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('Send')
            ->fillForm(fn (Customer $record): array => [
                'to' => $record->email,
            ])
            ->schema([
                TextInput::make('to')->label('To')->email()->disabled()->dehydrated(),
                TextInput::make('subject')->label('Subject')->required(),
                RichEditor::make('body')->label('Body')->required()->columnSpanFull(),
            ])
            ->before(fn (Customer $record) => static::authorizeMutation('update', $record))
            ->action(function (Customer $record): void {
                Notification::make()
                    ->title("Email sent to {$record->name}")
                    ->success()
                    ->send();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('addresses'))
            ->columns([
                TextColumn::make('name')->searchable(isIndividual: true)->sortable()->weight('medium'),
                TextColumn::make('email')->label('Email address')->searchable(isIndividual: true, isGlobal: false)->sortable()->copyable(),
                TextColumn::make('country')
                    ->state(fn (Customer $record): ?string => $record->addresses->first()?->country?->getLabel())
                    ->toggleable(),
                TextColumn::make('phone')->searchable()->sortable()->toggleable(),
            ])
            ->defaultSort('name')
            ->stackedOnMobile()
            ->filters([TrashedFilter::make()])
            ->recordActions([
                static::sendEmailAction(),
                Action::make('Edit')->icon('pencil')->url(static::rowRouteUrl('edit')),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action(route('shop.customers.bulk-delete', absolute: false)),
            ]);
    }
}
