<?php

namespace App\Pages;

use App\Models\Team;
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
                                        ->schema([
                                            TextInput::make('project')
                                                ->label('Project name')
                                                ->placeholder('Apollo')
                                                ->required(),
                                            TextInput::make('contact_email')
                                                ->label('Contact email')
                                                ->placeholder('ada@example.com')
                                                ->required(),
                                            // ADR-0046 inside a wizard step. The
                                            // created id lands in the one form
                                            // every step shares, so this step's
                                            // gate validates it through the same
                                            // scoped Precognition round trip as
                                            // its siblings: the channel adds no
                                            // step-aware machinery because the
                                            // step needed none.
                                            Select::make('team_id')
                                                ->label('Team')
                                                ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all())
                                                ->createOptionForm([
                                                    TextInput::make('name')->label('Team name')->required(),
                                                ])
                                                ->createOptionUrl(route('oriel-teams.store', absolute: false))
                                                ->createOptionModalHeading('New team'),
                                        ]),
                                    // The compound field is here on purpose: its
                                    // child rule is `invites.*`, which a step's
                                    // gate only reaches because it sends the
                                    // wildcard beside the name (ADR-0041 W2).
                                    Step::make('People')
                                        ->description('Optional. Up to five invitations.')
                                        ->columns(1)
                                        ->schema([
                                            TagsInput::make('invites')
                                                ->label('Invite by email')
                                                ->placeholder('Add an address'),
                                            // ADR-0043 I1, now at the browser
                                            // layer. A repeater's rule keys are
                                            // three segments deep, so this step
                                            // only gates on them because it
                                            // sends `tasks.*.name` rather than
                                            // the `tasks` / `tasks.*` pair the
                                            // ADR-0041 rule of thumb produces.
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
            // ADR-0087: the wizard's OWN two words. The modal already carries a
            // submitLabel, so the last step's button is a contest the wizard
            // wins; and the cancel is a control this modal did not have at all
            // until the word arrived with it.
            Section::make('A wizard that labels its own controls')
                ->description('The modal says "Save the setup" and the wizard says "Create the team", so the last step reads the wizard\'s word. Cancel appears on the first step only.')
                ->schema([
                    Action::make('Set up a team')
                        ->action(route('oriel-wizard.store', absolute: false))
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
            // ADR-0041 W3: legal outside a form, and gate-free by construction
            // rather than by flag, since there is no form to validate against.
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
            // ADR-0090. The strip suppressed, which is what an author reaches for
            // when the surrounding page already says where the reader is. The
            // panels keep their names: with the strip gone the button that named
            // each one is gone too, so each panel names itself from its own step
            // label instead.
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
            // ADR-0094. hiddenLabel() on a STEP hides the word and keeps the
            // name: the marker still carries its label to a screen reader, so
            // an icon-only strip is still readable. The unflagged last step is
            // the control.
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
