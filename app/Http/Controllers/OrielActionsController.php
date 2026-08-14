<?php

namespace App\Http\Controllers;

use App\Http\Requests\SetupWizardRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

class OrielActionsController extends Controller
{
    public function notify(Request $request): RedirectResponse
    {
        Notification::make()
            ->title('Test notification sent')
            ->body('This is a demo notification raised by an action.')
            ->success()
            ->send();

        return back();
    }

    public function info(Request $request): RedirectResponse
    {
        Notification::make()
            ->title('Heads up')
            ->body('This is an informational notification raised by a success-colored action.')
            ->info()
            ->send();

        return back();
    }

    public function reset(Request $request): RedirectResponse
    {
        // A demo action: there are no real records to clear, so this only
        // proves the confirm to POST to flash to redirect round trip.
        Notification::make()
            ->title('Demo data reset')
            ->body('The demo records have been restored to their defaults.')
            ->warning()
            ->send();

        return back();
    }

    /**
     * ADR-0035 N6: a notification carrying actions. One url action and one
     * confirming action, deliberately, because between them they prove the whole
     * reused machinery: an in-toast button is a real Action node rendered by the
     * same OrielAction a page renders, so navigation, the hoisted confirmation
     * dialog, the danger colour, and the Inertia dispatch all arrive with no
     * toast-specific code. Persistent, because a toast holding a decision has no
     * business timing out while the reader is reading it.
     */
    public function notifyWithActions(): RedirectResponse
    {
        Notification::make()
            ->title('Project archived')
            ->body('It has left the active list.')
            ->warning()
            ->persistent()
            ->actions([
                Action::make('View projects')->url(route('projects.index', absolute: false)),
                Action::make('Undo')
                    ->action(route('oriel-actions.notify', absolute: false))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Undo the archive?')
                    ->modalDescription('The project returns to the active list.')
                    ->modalSubmitActionLabel('Undo it')
                    ->modalCancelActionLabel('Leave it archived'),
            ])
            ->send();

        return back();
    }

    /**
     * A persistent notification with an explicit icon and icon colour (ADR-0035
     * N1a/N1c): it stays until dismissed, and the icon comes from the renderer's
     * curated registry rather than the status glyph.
     */
    public function notifyPersistent(): RedirectResponse
    {
        Notification::make()
            ->title('Import still running')
            ->body('This stays until you dismiss it.')
            ->icon('circle-alert')
            ->iconColor('info')
            ->persistent()
            ->send();

        return back();
    }

    /**
     * The predictable-id demo (ADR-0035 N1b). Two sends under ONE id in one
     * request: the second replaces the first in place rather than stacking a
     * second toast, which is what makes a chosen id worth reaching for. The old
     * behaviour dropped the second payload silently.
     */
    public function notifyReplace(): RedirectResponse
    {
        Notification::make('import-progress')->title('Import: 1 of 2 files')->info()->send();
        Notification::make('import-progress')->title('Import: 2 of 2 files done')->success()->send();

        return back();
    }

    /**
     * ADR-0065 D3, the sender half. A persistent notification under a PREDICTABLE
     * id, which is what makes closing it later possible at all: an id nobody chose
     * is random, so nothing can name it afterwards. Persistence is what makes
     * closing worth doing, since anything else has usually gone by itself, and
     * v5's own documented example pairs the two the same way.
     */
    public function notifySticky(): RedirectResponse
    {
        Notification::make('sticky-notice')
            ->title('Export in progress')
            ->body('This one stays until the server says otherwise.')
            ->icon('circle-alert')
            ->iconColor('info')
            ->persistent()
            ->send();

        return back();
    }

    /**
     * ADR-0065 D3, the closing half. The server dismisses a toast it sent earlier,
     * by the id it sent it under.
     *
     * Closing an id that is no longer on screen does nothing and says nothing,
     * which is deliberate: the reader may have dismissed it by hand a moment
     * before, and that is not an error worth reporting to anyone.
     */
    public function dismissSticky(): RedirectResponse
    {
        Effect::closeNotification('sticky-notice')->send();

        return back();
    }

    /**
     * ADR-0065 D2. The server tells the PAGE'S OWN JavaScript that something
     * happened, and Oriel neither knows nor cares what listens.
     *
     * Nothing renders from this. That is the point: the effect leaves Oriel
     * entirely, arriving as an ordinary window CustomEvent whose `detail` is the
     * payload built here. What a listener does with it is the host's business, and
     * the host is the only thing that registers one.
     */
    public function announce(): RedirectResponse
    {
        Effect::event('oriel-playground:announced', ['source' => 'the actions demo'])->send();

        return back();
    }

    /**
     * The multi-step modal's submit (ADR-0041 S1). One route for the whole
     * wizard: each step's Next reaches this same URL as a precognitive
     * validate-only request scoped to that step, so the body below runs only on a
     * real submit that satisfied every rule.
     */
    public function setup(SetupWizardRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Notification::make()
            ->title($validated['project'].' set up')
            ->body('Three steps, one route, one FormRequest.')
            ->success()
            ->send();

        return back();
    }

    /**
     * The first modal in the surviving chain (ADR-0018 D6). It is authored with
     * the same vocabulary as a clicked modal action and handed to
     * Effect::openModal, so it carries its field defaults inline and fetches no
     * prefill.
     */
    private function chainStepOne(): Action
    {
        return Action::make('Step one')
            ->action(route('oriel-actions.chain.one', absolute: false))
            ->modalHeading('What are you setting up?')
            ->modalDescription('The next step is chosen from this answer, which is why this is a chain rather than a wizard.')
            ->modalSubmitActionLabel('Continue')
            ->schema([
                Radio::make('kind')
                    ->label('Kind')
                    ->options(['solo' => 'Just me', 'team' => 'A team'])
                    ->default('solo')
                    ->required(),
            ]);
    }

    /**
     * The SECOND step, computed. This is the capability a wizard cannot express
     * and the reason one effects-chain demo survives the ADR-0041 conversion: the
     * wizard's steps are all declared before the reader answers anything, whereas
     * this step's schema, heading, and submit label are decided from what step one
     * submitted. Filament v5 cannot express it either, since its Wizard's steps
     * are a static schema too.
     */
    private function chainStepTwo(string $kind): Action
    {
        $action = Action::make('Step two')
            ->action(route('oriel-actions.chain.two', absolute: false))
            ->modalSubmitActionLabel('Finish');

        return $kind === 'team'
            ? $action
                ->modalHeading('Who is joining?')
                ->modalDescription('This step exists because step one said "a team".')
                ->schema([
                    TagsInput::make('members')->label('Members')->placeholder('Add an address'),
                ])
            : $action
                ->modalHeading('Name your workspace')
                ->modalDescription('A solo setup skips the member step entirely.')
                ->schema([
                    TextInput::make('workspace')->label('Workspace name')->required(),
                ]);
    }

    /**
     * Opens the first modal of the chain through an effect, so the whole chain is
     * driven server-side from one plain trigger.
     */
    public function chainStart(): RedirectResponse
    {
        Effect::openModal($this->chainStepOne())->send();

        return back();
    }

    /**
     * Step one's submit. It flashes an open-modal effect carrying a step BUILT
     * from the answer; the client closes step one on success by default (ADR-0018
     * amendment A1), so the flashed open nets one modal with no further click. A
     * validation failure fires onError and keeps step one open with its errors.
     */
    public function chainOne(Request $request): RedirectResponse
    {
        $validated = $request->validate(['kind' => ['required', 'in:solo,team']]);

        Effect::openModal($this->chainStepTwo($validated['kind']))->send();

        return back();
    }

    /**
     * The chain's last step. Which fields arrive here depends on the branch step
     * one took, so the rules are assembled the same way.
     */
    public function chainTwo(Request $request): RedirectResponse
    {
        $request->validate($request->has('members')
            ? ['members' => ['array'], 'members.*' => ['email']]
            : ['workspace' => ['required', 'string', 'min:2']]);

        Notification::make()
            ->title('Setup complete')
            ->body('The chain chose its own second step.')
            ->success()
            ->send();

        return back();
    }
}
