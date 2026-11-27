<?php

namespace App\Resources\Blog;

use App\Models\Blog\Author;
use App\Resources\Blog\Pages\ManageAuthors;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * The demo's blog authors (`app/Filament/Resources/Blog/Authors`): a manage records resource whose
 * table is layout columns, a name over an email beside the two handles, with create, edit and the
 * row writes as modals posting to the routes AuthorActionsController answers.
 *
 * shortcut: the demo draws the GitHub and X brand marks from its own SVG icons, lucide ships no brand icons, so the handles and their actions draw `git-branch` and `at-sign`; a host brand icon set unlocks it.
 */
class AuthorResource extends Resource
{
    protected static ?string $model = Author::class;

    /** The route names' prefix; the url is the demo's. */
    protected static ?string $slug = 'blog-authors';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'users';

    protected static ?string $navigationGroup = 'Blog';

    protected static ?int $navigationSort = 12;

    /** The demo's one page. */
    public static function getPages(): array
    {
        return ['index' => ManageAuthors::class];
    }

    /**
     * shortcut: the demo links a result to the list with the author's modal open (`?tableAction=`), Oriel has no table action addressed by url, so the result opens the list searched for the author; a url addressed record action unlocks it.
     */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        /** @var Author $record */
        return static::getUrl('index').'?'.http_build_query(['search' => $record->name]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }

    /**
     * The demo's AuthorForm, for the create and edit modals and the request that validates them.
     *
     * @return list<Component>
     */
    public static function fields(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('name')->label('Name')->required()->maxLength(255),
            TextInput::make('email')->label('Email address')->required()->maxLength(255)->email(),
            PostResource::richEditor('bio')->label('Bio')->columnSpanFull(),
            TextInput::make('github_handle')->label('GitHub handle')->maxLength(255),
            TextInput::make('twitter_handle')->label('Twitter handle')->maxLength(255),
        ])];
    }

    /** The demo's CreateAction in ManageAuthors' header. */
    public static function createAction(): Action
    {
        $action = Action::make('New author')
            ->key('create')
            ->action('/blog/authors')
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
                Split::make([
                    Stack::make([
                        TextColumn::make('name')->searchable()->sortable()->weight('medium')->alignStart(),
                        TextColumn::make('email')->label('Email address')->searchable()->sortable()->color('gray')->alignStart(),
                    ])->space(1),
                    Stack::make([
                        TextColumn::make('github_handle')->label('GitHub handle')->icon(fn (?string $state): ?string => blank($state) ? null : 'git-branch')->alignStart(),
                        TextColumn::make('twitter_handle')->label('Twitter handle')->icon(fn (?string $state): ?string => blank($state) ? null : 'at-sign')->alignStart(),
                    ])->space(2),
                ])->from('md'),
            ])
            ->defaultSort('name')
            ->recordActions([
                ActionGroup::make([
                    Action::make('View GitHub')
                        ->key('view_github')
                        ->icon('git-branch')
                        ->color('gray')
                        ->url(fn (Author $record): string => 'https://github.com/'.rawurlencode((string) $record->github_handle))
                        ->openUrlInNewTab()
                        ->hidden(fn (?Author $record): bool => blank($record?->github_handle)),
                    Action::make('View Twitter')
                        ->key('view_twitter')
                        ->icon('at-sign')
                        ->color('gray')
                        ->url(fn (Author $record): string => 'https://x.com/'.rawurlencode((string) $record->twitter_handle))
                        ->openUrlInNewTab()
                        ->hidden(fn (?Author $record): bool => blank($record?->twitter_handle)),
                    Action::make('Edit')
                        ->key('edit')
                        ->icon('pencil')
                        ->action('/blog/authors/{key}')
                        ->method('put')
                        ->prefill()
                        ->modalHeading(static::recordConfirmationHeading('resources.edit_title'))
                        ->modalWidth(Width::FourExtraLarge)
                        ->modalSubmitActionLabel('Save changes')
                        ->schema(static::fields()),
                    DeleteAction::make()->icon('trash-2')->action('/blog/authors/{key}')->modalHeading(static::recordConfirmationHeading('resources.delete_title')),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->action('/blog/authors/bulk-delete'),
            ]);
    }
}
