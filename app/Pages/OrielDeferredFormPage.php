<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/**
 * A layout container deferred inside a page form. The budget section is withheld on the first
 * response and arrives when it scrolls into view. The note above it reads the withheld budget,
 * showing what a condition sees before the field is sent; the note inside reads the live status,
 * showing that what arrives is built against the reader's entries. A submit pressed before the
 * section arrives waits for it.
 */
class OrielDeferredFormPage extends Page
{
    protected static ?string $title = 'Oriel Deferred Form';

    protected static ?string $navigationLabel = 'Section deferral';

    protected static ?string $navigationIcon = 'hourglass';

    protected static ?string $navigationGroup = 'Forms';

    protected static ?int $navigationSort = 43;

    /** The key the renderer names the section by in its loaded set. */
    public const string BUDGET_SECTION_KEY = 'project-budget';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Deferred form section')->level(1),

            Text::make('The budget section loads when it scrolls into view. Saving before it arrives waits for it, so the budget is always part of what is saved.'),

            self::projectForm(self::project()),
        ];
    }

    /** The project this demo edits: the first one, so the page needs no route key. */
    public static function project(): Project
    {
        return Project::query()->orderBy('id')->firstOrFail();
    }

    /**
     * Shared with the request that validates the submit, so the rules come from the schema the
     * page drew, withheld section included.
     */
    public static function projectForm(Project $project): Form
    {
        return Form::make(route('oriel-form-deferral.update', absolute: false))
            ->method('put')
            ->submitLabel('Save project')
            ->schema([
                TextInput::make('name')->label('Project name')->required()->maxLength(120),
                Select::make('status')
                    ->label('Status')
                    ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done'])
                    ->required()
                    ->live(),
                Text::make('Budgets above 100,000 need a second approver.')
                    ->visible(fn (Get $get): bool => is_numeric($budget = $get('budget')) && $budget > 100000),
                Section::make('Budget')
                    ->key(self::BUDGET_SECTION_KEY)
                    ->description('Loaded when this section scrolls into view.')
                    ->deferLoading()
                    ->schema([
                        TextInput::make('budget')->label('Budget')->required()->rules(['numeric', 'min:0']),
                        Text::make('A finished project keeps its budget for the record.')
                            ->visible(fn (Get $get): bool => $get('status') === 'done'),
                    ]),
            ])
            ->fill($project->only(['name', 'status', 'budget']));
    }
}
