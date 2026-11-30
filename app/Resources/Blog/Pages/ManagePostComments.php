<?php

namespace App\Resources\Blog\Pages;

use App\Models\Comment;
use App\Resources\Blog\PostResource;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Width;

/** The demo's ManagePostComments, in v5's own form: the post's comments on a page of their own, at `/blog/posts/{record}/comments`, their presets running on its call route. */
class ManagePostComments extends ManageRelatedRecords
{
    protected static string $relationship = 'comments';

    protected static ?string $navigationIcon = 'message-square-text';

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
            ->recordTitleAttribute('title')
            ->columns([
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('customer.name')->searchable()->sortable(),
                IconColumn::make('is_visible')->label('Public visibility')->sortable(),
            ])
            ->stackedOnMobile()
            // The demo's defaultSort('created_at', 'desc') names an undrawn column, so the base query carries it.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->latest())
            ->headerActions([CreateAction::make()])
            // v5 heads each by the table's record title; Oriel's bare presets name the model, so the title is given.
            ->recordActions([
                ViewAction::make()->modalWidth(Width::FourExtraLarge)->modalHeading(fn (Comment $record): string => "View {$record->title}"),
                EditAction::make()->modalHeading(fn (Comment $record): string => "Edit {$record->title}"),
                DeleteAction::make()->modalHeading(fn (Comment $record): string => "Delete {$record->title}"),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }
}
