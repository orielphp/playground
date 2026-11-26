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
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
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
                Action::make('View')
                    ->key('view')
                    ->icon('eye')
                    ->color('gray')
                    ->modalHeading('View comment')
                    ->modalCancelActionLabel('Close')
                    // Never submitted: the modal draws no submit, and the show read is the row's own url.
                    ->action($owned->getUrl('show'))
                    ->method('get')
                    ->modalSubmitAction(false)
                    // A row's record reaches its modal with the modal's form, and an entry reads the record of the form it sits in.
                    ->schema([
                        TextEntry::make('title')->state(fn (?Comment $record): ?string => $record?->title)->placeholder('Untitled'),
                        TextEntry::make('customer')->label('Customer')->state(fn (?Comment $record): ?string => $record?->customer?->name)->placeholder('No customer'),
                        IconEntry::make('is_visible')->label('Public visibility')->state(fn (?Comment $record): ?bool => $record?->is_visible),
                        // Stored by a rich editor, so drawn as sanitized HTML where the demo reads it as Markdown.
                        TextEntry::make('content')->state(fn (?Comment $record): ?string => $record?->content)->html()->placeholder('No content'),
                    ]),
                $owned->editAction(),
                $owned->deleteAction(),
            ])
            // shortcut: the demo puts Create in the header actions, but a manager gives its options route only to record and toolbar action modals, and this form's customer select searches; the options route reaching headerActions() unlocks the header placement.
            ->toolbarActions([$owned->createAction(), $owned->deleteBulkAction()]);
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
