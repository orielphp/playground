<?php

namespace App\Resources\Shop\RelationManagers;

use App\Http\Requests\Shop\CommentRequest;
use App\Models\Comment;
use App\Models\Shop\Product;
use App\Resources\Shop\ProductResource;
use App\Support\DemoNotifiable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Override;

/** The demo's product comments manager (`Products/RelationManagers/CommentsRelationManager.php`). */
class ProductCommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = CommentRequest::class;

    protected static ?string $updateRequest = CommentRequest::class;

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->label('Title')->required(),
            Select::make('customer_id')
                ->label('Customer')
                ->relationship('customer', 'name')
                ->searchable()
                ->required(),
            Toggle::make('is_visible')->label('Public visibility')->default(true),
            RichEditor::make('content')->label('Content')->required(),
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
                TextColumn::make('title')->searchable()->sortable()->weight('medium'),
                TextColumn::make('customer.name')->searchable()->sortable(),
                IconColumn::make('is_visible')->label('Public visibility')->sortable(),
            ])
            ->stackedOnMobile()
            // shortcut: the demo's defaultSort('created_at', 'desc') sorts by a column the table does not draw, Oriel's defaultSort() takes declared columns only, a default sort over any attribute unlocks it.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->latest());
    }

    #[Override]
    public static function getDeclaredTable(Model $parent): Table
    {
        return $parent instanceof Product ? static::editableTable($parent) : static::getTable($parent);
    }

    public static function editableTable(Product $parent): Table
    {
        $owned = static::for($parent, ProductResource::class);

        return $owned->getTable()
            ->recordActions([
                // v5's ViewAction draws an eye; Oriel's preset draws none by default.
                $owned->viewAction()->icon('eye')->modalHeading('View comment'),
                $owned->editAction(),
                $owned->deleteAction(),
            ])
            ->headerActions([$owned->createAction()])
            ->toolbarActions([$owned->deleteBulkAction()]);
    }

    /** The demo's CreateAction::after(): a database notification to the signed in reader. */
    #[Override]
    public static function handleRecordCreation(Model $parent, array $data): Model
    {
        /** @var Comment $comment */
        $comment = parent::handleRecordCreation($parent, $data);
        $recipient = DemoNotifiable::current();

        if ($recipient !== null && $parent instanceof Product) {
            Notification::make()
                ->title('New comment')
                ->icon('message-square')
                ->body("{$comment->customer?->name} commented on product ({$parent->name}).")
                ->sendToDatabase($recipient);
        }

        return $comment;
    }
}
