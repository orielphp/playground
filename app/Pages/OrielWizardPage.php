<?php

namespace App\Pages;

use App\Models\Team;
use Illuminate\Support\Arr;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

class OrielWizardPage extends Page
{
    protected static ?string $title = 'Oriel Wizard';

    protected static ?string $navigationLabel = 'Wizard';

    protected static ?string $navigationIcon = 'wand-sparkles';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('A gated wizard')
                ->description('Each Next validates only that step, through one Precognition round trip to the form\'s own FormRequest. There is no per-step endpoint.')
                ->schema([
                    Form::make(route('oriel-wizard.store', absolute: false))
                        ->submitLabel('Create project')
                        ->schema([
                            Wizard::make()
                                ->label('Create a project')
                                ->persistStepInQueryString()
                                ->nextAction(fn (Action $action): Action => $action->label('Continue'))
                                ->steps([
                                    Step::make('Project')
                                        ->description('Name it and say who to reply to.')
                                        ->columns(2)
                                        ->schema([
                                            TextInput::make('project')
                                                ->label('Project name')
                                                ->placeholder('Apollo')
                                                ->required(),
                                            TextInput::make('contact_email')
                                                ->label('Contact email')
                                                ->placeholder('ada@example.com')
                                                ->required(),
                                            // The create-option select inside a step. The created
                                            // id lands in the one form every step shares, so this
                                            // step's gate validates it through the same scoped
                                            // round trip as its siblings; the channel needs no
                                            // step-aware machinery.
                                            Select::make('team_id')
                                                ->label('Team')
                                                ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all())
                                                ->createOptionForm([
                                                    TextInput::make('name')->label('Team name')->required(),
                                                ])
                                                ->createOptionUrl(route('oriel-teams.store', absolute: false))
                                                ->createOptionModalHeading('New team'),
                                        ]),
                                    // The compound field is here on purpose: its child rule
                                    // `invites.*` is reached by the step gate only because it
                                    // sends the wildcard beside the name.
                                    Step::make('People')
                                        ->description('Optional. Up to five invitations.')
                                        ->columns(1)
                                        ->schema([
                                            TagsInput::make('invites')
                                                ->label('Invite by email')
                                                ->placeholder('Add an address'),
                                            // A repeater's rule keys are three segments deep, so
                                            // this step gates on them only because it sends
                                            // `tasks.*.name` rather than the `tasks` / `tasks.*`
                                            // pair.
                                            Repeater::make('tasks')
                                                ->label('First tasks')
                                                ->addActionLabel('Add task')
                                                ->itemLabel(fn (array $state): ?string => is_string($state['name'] ?? null) && $state['name'] !== ''
                                                    ? $state['name']
                                                    : null)
                                                ->reorderable()
                                                ->defaultItems(0)
                                                ->maxItems(3)
                                                ->schema([
                                                    TextInput::make('name')
                                                        ->label('Task')
                                                        ->placeholder('Name the task'),
                                                ]),
                                        ]),
                                    Step::make('Review')
                                        ->description('The owner has to differ from the contact.')
                                        ->columns(2)
                                        ->schema([
                                            TextInput::make('owner_email')
                                                ->label('Owner email')
                                                ->placeholder('grace@example.com')
                                                ->required(),
                                            Radio::make('plan')
                                                ->label('Plan')
                                                ->options(['free' => 'Free', 'team' => 'Team'])
                                                ->default('free'),
                                            Checkbox::make('confirm')
                                                ->label('These details are right'),
                                        ]),
                                ]),
                        ]),
                ]),
            // The wizard's own two words. The modal already carries a submitLabel, so the last
            // step's button is a contest the wizard wins; the cancel is a control this modal
            // lacked until the word arrived.
            Section::make('A wizard that labels its own controls')
                ->description('The modal says "Save the setup" and the wizard says "Create the team", so the last step reads the wizard\'s word. Cancel appears on the first step only.')
                ->schema([
                    Action::make('Set up a team')
                        ->action(fn (array $data) => Notification::make()->title(Arr::string($data, 'project').' created')->success()->send())
                        ->modalHeading('Set up a team')
                        ->modalSubmitActionLabel('Save the setup')
                        ->schema([
                            Wizard::make()
                                ->label('Set up a team')
                                ->submitLabel('Create the team')
                                ->cancelLabel('Not now')
                                ->steps([
                                    Step::make('Team')
                                        ->schema([
                                            TextInput::make('project')
                                                ->label('Team name')
                                                ->default('Platform'),
                                        ]),
                                    Step::make('Confirm')
                                        ->schema([
                                            TextInput::make('reply_to')
                                                ->label('Reply-to address')
                                                ->default('team@example.com'),
                                        ]),
                                ]),
                        ]),
                ]),
            // Legal outside a form, and gate-free because there is no form to validate against.
            Section::make('A read-only stepper')
                ->description('The same node with no enclosing form: a progress display rather than a gate.')
                ->schema([
                    Wizard::make()
                        ->label('Onboarding progress')
                        ->skippable()
                        ->steps([
                            Step::make('Sign up')
                                ->icon('circle-check')
                                ->schema([Text::make('Your account is ready.')]),
                            Step::make('Invite your team')
                                ->description('Nobody else has joined yet.')
                                ->schema([Text::make('Send an invitation from the members page.')]),
                            Step::make('Ship something')
                                ->schema([Text::make('Then this step completes itself.')]),
                        ]),
                ]),
            // The strip suppressed, for a page that already says where the reader is. With the
            // strip's buttons gone, each panel names itself from its own step label.
            Section::make('A wizard with no step strip')
                ->description('hiddenHeader() removes the progress markers. Next and Back still move, and each panel is still named for assistive technology.')
                ->schema([
                    Wizard::make()
                        ->label('Import the records')
                        ->hiddenHeader()
                        ->skippable()
                        ->steps([
                            Step::make('Upload')
                                ->schema([Text::make('Choose the file to read.')]),
                            Step::make('Map the columns')
                                ->schema([Text::make('Then say which column is which.')]),
                        ]),
                ]),
            // hiddenLabel() on a step hides the word and keeps the name, so an icon-only strip is
            // still readable to a screen reader. The unflagged last step is the control.
            Section::make('A stepper with icon-only markers')
                ->description('hiddenLabel() takes each step\'s word out of the picture and leaves it in the accessible name.')
                ->schema([
                    Wizard::make()
                        ->label('Release checklist')
                        ->skippable()
                        ->steps([
                            Step::make('Build')
                                ->icon('circle-check')
                                ->hiddenLabel()
                                ->schema([Text::make('The artifact is built.')]),
                            Step::make('Verify')
                                ->icon('check')
                                ->hiddenLabel()
                                ->schema([Text::make('Then the suite runs against it.')]),
                            Step::make('Publish')
                                ->schema([Text::make('This one keeps its word, as the control.')]),
                        ]),
                ]),
        ];
    }
}
