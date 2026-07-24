<?php

namespace App\Resources;

use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use App\Support\StackOptions;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The ADR-0029 flagship: List, Create, and Edit for projects from this one
 * class. The routes ride under /oriel-projects (ProjectResource::routes in
 * routes/web.php); validation is owned by the two FormRequest classes; the
 * list page auto-links rows to the edit page and appends the "New project"
 * action because this table declares neither (R5), while the Delete row
 * action is the documented opt-in one-liner against the destroy route.
 */
class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $storeRequest = StoreProjectRequest::class;

    protected static ?string $updateRequest = UpdateProjectRequest::class;

    public static function form(Form $form): Form
    {
        // The one authored form serves Create and Edit: the page hands it in
        // pre-configured (action, method, submit label), and the Edit page
        // fills it from the record afterwards. The dressing is the ADR-0028
        // vocabulary: a two-column grid holding two sections.
        return $form->schema([
            Grid::make(2)->schema([
                Section::make('Overview')
                    ->description('What the project is and where it stands')
                    ->schema([
                        TextInput::make('name')->label('Name')->placeholder('Project name')->required(),
                        Select::make('status')
                            ->label('Status')
                            ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done'])
                            ->default('planned')
                            ->required(),
                        DatePicker::make('due_date')
                            ->label('Due date')
                            // Visual hint only: the popover trigger's accessible
                            // name comes from the field label, never from this.
                            ->placeholder('Pick a date')
                            ->native(false)
                            ->captionLayout('month-and-year'),
                        // ADR-0031 D6: a searchable relationship select. The
                        // options preload at serialization (deliberately capped
                        // low so the edit-value whereIn fallback is exercised on
                        // a real record), and searchable() rides the resource's
                        // own options route — no app controller needed.
                        Select::make('owner_id')
                            ->label('Owner')
                            ->placeholder('Search people')
                            ->relationship('owner', 'name')
                            ->searchable()
                            ->optionsLimit(5),
                    ]),
                Section::make('Details')
                    ->description('Context for whoever picks it up')
                    ->schema([
                        Textarea::make('description')->label('Description')->rows(5),
                        TagsInput::make('tags')
                            ->label('Tags')
                            ->placeholder('Add a tag')
                            ->suggestions(['sdui', 'laravel', 'vue', 'wire', 'demo', 'internal']),
                        // ADR-0031 D4/D1: a multiple() select over the popular
                        // subset, with the generic optionsUrl endpoint serving
                        // typed searches across the full catalogue (the
                        // static-shows-when-empty semantic, E2). The in: rule in
                        // the FormRequest is what accepts a value — the endpoint
                        // never creates trust.
                        Select::make('stack')
                            ->label('Stack')
                            ->placeholder('Add a technology')
                            ->options(StackOptions::POPULAR)
                            ->multiple()
                            ->searchDebounce(300)
                            ->optionsUrl(fn (): string => route('oriel-projects.stack-options', absolute: false)),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(Project::query())
            ->columns([
                // name and status carry no label(): the header derives from the
                // key at serialization (ADR-0024 amendment). Due keeps its
                // label, since "Due date" would derive otherwise.
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'done' => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('due_date')->label('Due')->date()->sortable(),
            ])
            ->recordActions([
                // The R5 opt-in Delete one-liner: the destroy route with the
                // existing danger + confirmation machinery.
                Action::make('Delete')
                    ->action('/oriel-projects/{key}')
                    ->method('delete')
                    ->color('danger')
                    ->requiresConfirmation(),
            ]);
    }
}
