<?php

namespace App\Resources\Blog;

use App\Models\Blog\PostCategory;
use App\Resources\Blog\Pages\ManageCategories;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * The demo's blog categories (`app/Filament/Resources/Blog/Categories`): a manage records resource,
 * so create, view, edit and every row write are modals on the list, posting to the routes
 * CategoryActionsController answers.
 */
class CategoryResource extends Resource
{
    protected static ?string $model = PostCategory::class;

    /** The route names' prefix, apart from the Shop's categories; the url is the demo's. */
    protected static ?string $slug = 'blog-categories';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'layers';

    protected static ?string $navigationGroup = 'Blog';

    protected static ?int $navigationSort = 11;

    /** The demo's one page. */
    public static function getPages(): array
    {
        return ['index' => ManageCategories::class];
    }

    /**
     * shortcut: the demo links a result to the list with its View modal open (`?tableAction=view&tableActionRecord=`), Oriel has no table action addressed by url, so the result opens the list searched for the category; a url addressed record action unlocks it.
     */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        /** @var PostCategory $record */
        return static::getUrl('index').'?'.http_build_query(['search' => $record->name]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    /**
     * The demo's CategoryForm, for the create and edit modals and the request that validates them.
     *
     * @return list<Component>
     */
    public static function fields(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('name')->label('Name')
                ->required()
                ->maxLength(255)
                ->live(onBlur: true)
                // Created only in a modal with no record, so the slug follows the name there alone.
                ->afterStateUpdated(fn (?PostCategory $record, mixed $state, Set $set) => $record === null ? $set('slug', Str::slug((string) $state)) : null),
            TextInput::make('slug')->label('Slug')->disabled()->dehydrated()->required()->maxLength(255),
            RichEditor::make('description')->label('Description')->columnSpanFull(),
            Toggle::make('is_visible')->label('Visibility')->default(true),
        ])];
    }

    /** The demo's CreateAction in ManageCategories' header. */
    public static function createAction(): Action
    {
        $action = Action::make('New post category')
            ->key('create')
            ->action('/blog/categories')
            ->modalHeading(static::chrome('resources.create_title', ['label' => static::titleCase(static::getModelLabel())]))
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel('Create')
            ->schema(static::fields());

        return $action->extraModalFooterActions([
            $action->makeModalSubmitAction('createAnother', ['another' => true])->label('Create & create another')->keepOpen(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                TextColumn::make('slug')->searchable()->sortable()->copyable()->toggleable(),
                IconColumn::make('is_visible')->label('Visibility'),
                TextColumn::make('updated_at')->label('Last modified at')->date()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->recordAction('view')
            ->recordActions([
                ActionGroup::make([
                    Action::make('Toggle visibility')
                        ->key('toggle_visibility')
                        ->label(fn (PostCategory $record): string => $record->is_visible ? 'Hide category' : 'Show category')
                        ->icon(fn (PostCategory $record): string => $record->is_visible ? 'eye-off' : 'eye')
                        ->color('gray')
                        ->action('/blog/categories/{key}/visibility'),
                    ViewAction::make()->icon('eye')->modalHeading(static::recordConfirmationHeading('resources.view_title'))->schema([
                        TextEntry::make('name')->label('Name')->inlineLabel(),
                        TextEntry::make('slug')->label('Slug')->copyable()->inlineLabel(),
                        TextEntry::make('description')->label('Description')->html()->placeholder('No description')->inlineLabel(),
                        IconEntry::make('is_visible')->label('Visibility')->inlineLabel(),
                        TextEntry::make('updated_at')->label('Last modified at')->dateTime()->inlineLabel(),
                    ]),
                    Action::make('Edit')
                        ->key('edit')
                        ->icon('pencil')
                        ->action('/blog/categories/{key}')
                        ->method('put')
                        ->prefill()
                        ->modalHeading(static::recordConfirmationHeading('resources.edit_title'))
                        ->modalWidth(Width::FourExtraLarge)
                        ->modalSubmitActionLabel('Save changes')
                        ->schema(static::fields()),
                    DeleteAction::make()->action('/blog/categories/{key}')->modalHeading(static::recordConfirmationHeading('resources.delete_title')),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action('/blog/categories/bulk-delete'),
            ]);
    }
}
