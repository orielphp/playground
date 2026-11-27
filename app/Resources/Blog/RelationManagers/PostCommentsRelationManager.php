<?php

namespace App\Resources\Blog\RelationManagers;

use App\Http\Requests\Shop\CommentRequest;
use App\Models\Blog\Post;
use App\Resources\Blog\PostResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Width;
use Override;

/** The demo's post Comments page (`Posts/Pages/ManagePostComments.php`), drawn as a manager (see ViewPost). */
class PostCommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = CommentRequest::class;

    protected static ?string $updateRequest = CommentRequest::class;

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->label('Title')->required(),
            Select::make('customer_id')->label('Customer')->relationship('customer', 'name')->searchable()->required(),
            Toggle::make('is_visible')->label('Public visibility')->default(true),
            PostResource::richEditor('content')->label('Content')->required(),
        ]);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            TextEntry::make('title')->placeholder('Untitled'),
            TextEntry::make('customer.name')->label('Customer')->placeholder('No customer'),
            IconEntry::make('is_visible')->label('Public visibility'),
            // Stored by a rich editor, so drawn as sanitized HTML where the demo reads it as Markdown.
            TextEntry::make('content')->html()->placeholder('No content'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('customer.name')->searchable()->sortable(),
                IconColumn::make('is_visible')->label('Public visibility')->sortable(),
            ])
            ->stackedOnMobile()
            // The demo's defaultSort('created_at', 'desc') names an undrawn column, so the base query carries it.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->latest());
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Post ? static::editableTable($parent) : static::getTable($parent);
    }

    /** The demo's Comments page table: New comment, View, Edit and Delete inline, and Delete selected. */
    public static function editableTable(Post $parent): Table
    {
        $owned = static::for($parent, PostResource::class);

        return $owned->getTable()
            ->recordActions([
                $owned->viewAction()->icon('eye')->modalWidth(Width::FourExtraLarge),
                // v5's table icons for its row presets.
                $owned->editAction()->icon('pencil'),
                $owned->deleteAction()->icon('trash-2'),
            ])
            ->headerActions([$owned->createAction()])
            ->toolbarActions([$owned->deleteBulkAction()]);
    }
}
