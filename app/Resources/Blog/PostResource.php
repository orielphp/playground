<?php

namespace App\Resources\Blog;

use App\Http\Requests\Blog\PostRequest;
use App\Models\Blog\Post;
use App\Resources\Blog\Pages\EditPost;
use App\Resources\Blog\Pages\ManagePostComments;
use App\Resources\Blog\Pages\ViewPost;
use App\Support\DateChip;
use App\Support\UploadClaims;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\ImageEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Support\SortExpression;
use Oriel\Oriel\Uploads\Upload;

/** The demo's blog posts (`app/Filament/Resources/Blog/Posts`), at the demo's `/blog/posts`. */
class PostResource extends Resource
{
    public const string IMAGES_DIRECTORY = 'blog/posts';

    protected static ?string $model = Post::class;

    /** The route names' prefix, apart from the Shop's; the urls are the demo's. */
    protected static ?string $slug = 'blog-posts';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $navigationIcon = 'file-text';

    protected static ?string $navigationGroup = 'Blog';

    protected static ?int $navigationSort = 10;

    protected static ?string $storeRequest = PostRequest::class;

    protected static ?string $updateRequest = PostRequest::class;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /** The tabs at the top, unless a page asks for another position with `?subnav=`: the render hooks shots show them all. */
    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::tryFrom(request()->string('subnav')->toString()) ?? parent::getSubNavigationPosition();
    }

    public static function getPages(): array
    {
        return [...parent::getPages(), 'comments' => ManagePostComments::class, 'view' => ViewPost::class, 'edit' => EditPost::class];
    }

    /** The demo's View, Edit and Comments tabs above each of the three pages. */
    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([ViewPost::class, EditPost::class, ManagePostComments::class]);
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'slug', 'author.name', 'postCategory.name'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Post $record */
        return array_filter(['Author' => $record->author?->name, 'Category' => $record->postCategory?->name], fn (?string $detail): bool => $detail !== null);
    }

    /** @return Builder<covariant Model> */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['author', 'postCategory']);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label('Title')
                    ->required()
                    ->live(onBlur: true)
                    ->maxLength(255)
                    ->afterStateUpdated(fn (?string $operation, ?string $state, Set $set) => $operation === 'create' ? $set('slug', Str::slug($state ?? '')) : null),
                TextInput::make('slug')->label('Slug')
                    ->disabled()
                    ->dehydrated()
                    ->required()
                    ->maxLength(255)
                    ->unique(Post::class, 'slug', ignoreRecord: true),
                static::richEditor('content')->label('Content')->required()->columnSpanFull(),
                Select::make('author_id')->label('Author')->relationship('author', 'name')->searchable()->required(),
                Select::make('post_category_id')->label('Post category')->relationship('postCategory', 'name')->searchable()->required(),
                DatePicker::make('published_at')->label('Publishing date'),
                // shortcut: the demo's SpatieTagsInput stores tags in their own tables, Oriel has no Spatie tags plugin, so a JSON list holds them; a tags relationship member unlocks it.
                TagsInput::make('tags')->label('Tags')->placeholder('New tag')->color('primary'),
            ]),
            Section::make('Image')->collapsible()->columnSpanFull()->schema([static::imageField()]),
        ]);
    }

    /**
     * v5's rich editor with its default Attach files, for every Blog editor: the images land on the
     * public disk through one route, which rebuilds this field to validate and store them.
     */
    public static function richEditor(string $name): RichEditor
    {
        return RichEditor::make($name)
            ->fileAttachmentsUsing('/blog/posts/attachments')
            ->fileAttachmentsDisk('public')
            ->fileAttachmentsDirectory('blog/attachments');
    }

    /**
     * Shared with the upload route, so the endpoint validates what the field declares.
     *
     * shortcut: the demo's SpatieMediaLibraryFileUpload keeps the file in a media collection with a 40px thumb conversion, Oriel has no media library plugin, so the post holds one path on the public disk; a media library member unlocks it.
     */
    public static function imageField(): FileUpload
    {
        return FileUpload::make('image')
            ->label('Image')
            ->hiddenLabel()
            ->uploadUrl(fn (): string => route('blog.posts.image', absolute: false))
            ->disk('public')
            ->acceptedFileTypes(['image/jpeg']);
    }

    /** The upload field claimed after the save commits and for this record (UploadClaims). */
    private const UPLOADS = ['image' => ['public', self::IMAGES_DIRECTORY, false]];

    /** @param  array<string, mixed>  $data */
    public static function handleRecordCreation(array $data): Model
    {
        return UploadClaims::save($data, self::UPLOADS, null, static fn (array $data): Model => parent::handleRecordCreation($data));
    }

    /** @param  array<string, mixed>  $data */
    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        return UploadClaims::save($data, self::UPLOADS, $record, static fn (array $data): Model => parent::handleRecordUpdate($record, $data));
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make()->columnSpanFull()->schema([
                Flex::make([
                    Grid::make(2)->schema([
                        Stack::make()->gap(4)->schema([
                            TextEntry::make('title')->label('Title'),
                            TextEntry::make('slug')->label('Slug')->copyable(),
                            TextEntry::make('published_at')->label('Publishing date')->badge()->date()->color('success')->placeholder('Not published'),
                        ]),
                        Stack::make()->gap(4)->schema([
                            TextEntry::make('author.name')->label('Author')->placeholder('No author'),
                            TextEntry::make('postCategory.name')->label('Category')->placeholder('Uncategorized'),
                            TextEntry::make('tags')->label('Tags')->badge()->color('primary'),
                        ]),
                    ]),
                    ImageEntry::make('image')->label('Image')->hiddenLabel()->disk('public')->imageHeight('8rem')->grow(false)
                        // The view's largest paint, so it outranks the page's other requests once drawn.
                        ->extraImgAttributes(['fetchpriority' => 'high']),
                ])->from('lg'),
            ]),
            Section::make('Content')->collapsible()->columnSpanFull()->schema([
                // The rich editor stores HTML, so html() reads it where the demo's prose()->markdown() reads Markdown; both draw in the prose treatment.
                TextEntry::make('content')->label('Content')->hiddenLabel()->html(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['author', 'postCategory']))
            ->columns([
                ImageColumn::make('image')
                    ->label('Image')
                    ->disk('public')
                    ->alt(fn (Post $record): string => "View {$record->title}"),
                TextColumn::make('title')->searchable()->sortable()->weight('medium'),
                TextColumn::make('slug')->searchable()->sortable()->copyable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('author.name')->searchable()->sortable()->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (Post $record): string => $record->isPublished() ? 'Published' : 'Draft')
                    ->color(fn (string $state): string => $state === 'Published' ? 'success' : 'primary'),
                TextColumn::make('postCategory.name')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('published_at')->label('Publishing date')->date()->sortable(),
            ])
            ->filters([
                Filter::make('published_at')
                    ->label('Published at')
                    ->schema([
                        DatePicker::make('published_from')->label('Published from')->placeholder(fn (): string => 'Dec 18, '.now()->subYear()->format('Y')),
                        DatePicker::make('published_until')->label('Published until')->placeholder(fn (): string => now()->format('M d, Y')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['published_from'] ?? null), fn (Builder $query): Builder => $query->whereDate('published_at', '>=', Arr::string($data, 'published_from')))
                        ->when(filled($data['published_until'] ?? null), fn (Builder $query): Builder => $query->whereDate('published_at', '<=', Arr::string($data, 'published_until'))))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        'published_from' => DateChip::label('Published from ', $data['published_from'] ?? null),
                        'published_until' => DateChip::label('Published until ', $data['published_until'] ?? null),
                    ])),
            ])
            // Drafts first, then the newest publishing date, as the demo lists them.
            ->defaultSort(SortExpression::column('published_at')->descending()->nullsFirst())
            ->recordActions([
                ActionGroup::make([
                    Action::make('Publish')
                        ->key('toggle_publish')
                        ->label(fn (Post $record): string => $record->isPublished() ? 'Unpublish' : 'Publish')
                        ->icon(fn (Post $record): string => $record->isPublished() ? 'circle-x' : 'rocket')
                        ->color(fn (Post $record): string => $record->isPublished() ? 'warning' : 'success')
                        ->authorize(fn (Post $record): bool => PolicyCheck::allows('update', $record))
                        ->action(function (Post $record): void {
                            $record->update(['published_at' => $record->isPublished() ? null : now()]);

                            Notification::make()->title($record->published_at ? 'Post published' : 'Post unpublished')->success()->send();
                        }),
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                ])->key('row-actions'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    /** The view page's Quick publish, on a draft, with the demo's key binding. */
    public static function quickPublishAction(): Action
    {
        return Action::make('Quick publish')
            ->key('quick_publish')
            ->icon('rocket')
            ->color('success')
            ->keyBindings(['mod+shift+p'])
            ->visible(fn (Post $record): bool => ! $record->isPublished())
            ->authorize(fn (Post $record): bool => PolicyCheck::allows('update', $record))
            ->action(function (Post $record): void {
                $record->update(['published_at' => now()]);

                Notification::make()->title('Post published')->success()->send();
            });
    }

    public static function unpublishAction(): Action
    {
        return Action::make('Unpublish')
            ->key('unpublish')
            ->icon('circle-x')
            ->color('warning')
            ->visible(fn (Post $record): bool => $record->isPublished())
            ->authorize(fn (Post $record): bool => PolicyCheck::allows('update', $record))
            ->action(function (Post $record): void {
                $record->update(['published_at' => null]);

                Notification::make()->title('Post unpublished')->warning()->send();
            });
    }
}
