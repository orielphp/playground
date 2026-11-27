<?php

namespace App\Http\Controllers;

use App\Http\Requests\SetupWizardRequest;
use App\Pages\OrielActionsPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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

    /**
     * Every "Notify by" button posts here. The channel is its sealed argument, read through the
     * action the page builds; a changed or borrowed seal is refused before this runs.
     */
    public function notifyBy(Request $request): RedirectResponse
    {
        $channel = OrielActionsPage::notifyBy()->argumentsFromRequest($request)['channel'] ?? null;

        abort_unless(in_array($channel, ['email', 'sms'], true), 422, 'Unknown channel.');

        Notification::make()
            ->title($channel === 'sms' ? 'Sent by text message' : 'Sent by email')
            ->body('One handler served both buttons; the channel came from the button\'s own arguments.')
            ->success()
            ->send();

        return back();
    }

    /** The note modal's two submits. Nothing is written: the demo reports which one was pressed. */
    public function note(Request $request): RedirectResponse
    {
        $request->validate(['body' => ['required', 'string', 'max:500']]);

        $another = (OrielActionsPage::newNote()->argumentsFromRequest($request)['another'] ?? false) === true;

        Notification::make()
            ->title($another ? 'Note saved. Add the next one.' : 'Note saved.')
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
     * A notification carrying one url action and one confirming action, which between them
     * exercise the reused machinery: an in-toast button is a real Action node rendered by the same
     * OrielAction, so navigation, the hoisted confirmation, the danger colour and the Inertia
     * dispatch need no toast-specific code. Persistent, because a toast holding a decision must
     * not time out.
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
     * A persistent notification with an explicit icon and icon colour: it stays until dismissed,
     * and the icon comes from the renderer's registry rather than the status glyph.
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
     * Two sends under one id in one request: the second replaces the first in place rather than
     * stacking a second toast.
     */
    public function notifyReplace(): RedirectResponse
    {
        Notification::make('import-progress')->title('Import: 1 of 2 files')->info()->send();
        Notification::make('import-progress')->title('Import: 2 of 2 files done')->success()->send();

        return back();
    }

    /**
     * A persistent notification under a predictable id, which is what lets the server close it
     * later; v5's documented example pairs the two the same way.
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
     * The server dismisses a toast it sent earlier, by its id. An id no longer on screen is a
     * silent no-op: the reader may have dismissed it by hand.
     */
    public function dismissSticky(): RedirectResponse
    {
        Effect::closeNotification('sticky-notice')->send();

        return back();
    }

    /**
     * Tells the page's own JavaScript that something happened, as a window CustomEvent whose
     * `detail` is this payload. Nothing renders from it; what a listener does is the host's
     * business.
     */
    public function announce(): RedirectResponse
    {
        Effect::event('oriel-playground:announced', ['source' => 'the actions demo'])->send();

        return back();
    }

    /**
     * The multi-step modal's submit. Each step's Next reaches this same URL as a precognitive
     * validate-only request scoped to that step, so the body runs only on a real submit that
     * satisfied every rule.
     */
    public function setup(SetupWizardRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Notification::make()
            ->title(Arr::string($validated, 'project').' set up')
            ->body('Three steps, one route, one FormRequest.')
            ->success()
            ->send();

        return back();
    }

    /**
     * The first modal of the chain, authored like a clicked modal action and handed to
     * Effect::openModal, so it carries its field defaults inline and fetches no prefill.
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
     * The second step, computed from what step one submitted: its schema, heading and submit
     * label. A wizard cannot express that (its steps are declared up front, in v5 too), which is
     * why this chain demo exists.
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
                    TagsInput::make('members')->label('Members')->placeholder('Add an address')->suggestions(['ada@example.com', 'grace@example.com']),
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
     * Step one's submit. It flashes an open-modal effect carrying a step built from the answer;
     * the client closes step one on success, so the flashed open nets one modal with no further
     * click. A validation failure keeps step one open with its errors.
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
