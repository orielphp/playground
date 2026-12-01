<?php

namespace App\Pages;

use App\Models\Project;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * The smallest surfaces for what only a browser proves about actions Oriel runs itself (ADR-0170)
 * and the v5 action features the showcase draws nowhere: affix and hint actions writing another
 * field, a toast's dispatch(), url actions the browser follows, a primary menu item, a halt keeping
 * a confirmation open, a link's sealed arguments, a column's cell action, a per row postToUrl(), the
 * authorization tooltip and notification, a rate limit, a halted bulk menu item and a partly refused
 * bulk delete.
 */
class OrielCallRoutePage extends Page
{
    protected static ?string $title = 'Oriel Call Route';

    protected static ?string $navigationLabel = 'Call route';

    protected static ?string $navigationIcon = 'zap';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 300;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $other = str_contains(Request::getHost(), 'localhost') ? str_replace('localhost', '127.0.0.1', Request::getSchemeAndHttpHost()) : str_replace(Request::getHost(), 'localhost', Request::getSchemeAndHttpHost());

        return [
            Section::make('Field actions')->schema([
                self::fieldActionsForm(),
            ]),
            Section::make('Guarded actions')->schema([
                Actions::make([
                    Action::make('Tipped')->key('tipped')->color('gray')->authorize(fn (): Response => Response::deny('Only an editor may publish'))->authorizationTooltip()->action(fn () => null),
                    Action::make('Told')->key('told')->color('gray')->authorize(fn (): Response => Response::deny('Only an editor may export'))->authorizationNotification()->action(fn () => null),
                    Action::make('Limited')->key('limited')->color('gray')->rateLimit(1)->action(fn () => Notification::make()->title('Sent once')->success()->send()),
                ]),
            ]),
            Section::make('Page actions')->schema([
                Actions::make([
                    Action::make('Send toast')->key('send-toast')->action(fn () => Notification::make()->title('Report ready')->actions([
                        Action::make('Refresh')->dispatch('report-refreshed', ['report' => 7]),
                        Action::make('Mark all read')->url('/oriel-notifications/read-all')->postToUrl(),
                    ])->send()),
                    Action::make('Download example')->key('download')->color('gray')->url('/blog/categories/import/import/example'),
                    Action::make('Other origin')->key('other-origin')->color('gray')->url($other.'/oriel-check'),
                    // The modal's second field asks for the focus as the modal opens, ahead of the first.
                    Action::make('Name report')->key('name-report')->color('gray')
                        ->schema([TextInput::make('title')->label('Title')->required(), TextInput::make('owner')->label('Owner')->autofocus()])
                        ->action(fn (array $data) => Notification::make()->title('Report named '.Str::of($data['title'])->toString())->success()->send()),
                ]),
            ]),
            Table::make('projects')
                ->query(Project::query()->orderBy('id'))
                ->columns([
                    TextColumn::make('name')->label('Name')->action(
                        Action::make('Rename')->key('rename')->action(fn (Project $record) => $record->update(['name' => "{$record->name} (renamed)"])),
                    ),
                    TextColumn::make('status')->label('Status'),
                    TextColumn::make('description')->label('Description'),
                ])
                ->recordActions([
                    Action::make('Lock')->key('lock')->icon('lock')->color('gray')
                        ->authorize(fn (Project $record): Response => $record->name === 'Locked' ? Response::deny('A locked project stays as it is') : Response::allow())
                        ->authorizationTooltip()
                        ->action(fn (Project $record) => $record->update(['status' => 'locked'])),
                    // A schema built per row from its record: the modal shows that row's values.
                    Action::make('Details')->key('details')->icon('info')->color('gray')
                        ->schema(fn (Project $record): array => [
                            TextInput::make('name')->label('Name')->default($record->name)->disabled(),
                            TextInput::make('status')->label('Status')->default($record->status)->disabled(),
                        ])
                        ->modalSubmitActionLabel('Done')
                        ->action(fn (Project $record) => Notification::make()->title("Checked {$record->name}")->success()->send()),
                    Action::make('Pin')->key('pin')->icon('pin')->color('gray')->requiresConfirmation()
                        ->url(fn (Project $record): string => "/oriel-call-route/pin/{$record->id}")
                        ->postToUrl(),
                    ActionGroup::make([
                        Action::make('Feature')->key('feature')->icon('star')->color('primary')
                            ->action(fn (Project $record) => $record->update(['status' => 'featured'])),
                        Action::make('Archive')->key('archive')->icon('archive')->requiresConfirmation()
                            ->before(function (Project $record, Action $action): void {
                                if ($record->name === 'Halted') {
                                    Notification::make()->title('This project cannot be archived')->danger()->send();
                                    $action->halt();
                                }
                            })
                            ->action(fn (Project $record) => $record->update(['status' => 'archived'])),
                        // A confirmation draws at md unless it names a width, as v5's: this one names 2xl.
                        Action::make('Tag')->key('tag')->icon('tag')->requiresConfirmation()->modalWidth(Width::TwoExtraLarge)->arguments(['label' => 'none', 'tone' => 'plain'])
                            // Read by the modal's closures: a link's arguments merged over these.
                            ->modalHeading(fn (Project $record, array $arguments): string => sprintf('Tag %s as %s (%s)', $record->name, $arguments['label'] ?? '', $arguments['tone'] ?? ''))
                            ->action(fn (Project $record, array $arguments) => $record->update(['description' => 'Tagged '.(is_string($arguments['label'] ?? null) ? $arguments['label'] : 'none')])),
                    ])->key('row-actions'),
                ])
                ->toolbarActions([
                    ActionGroup::make([
                        BulkAction::make('Purge')->key('purge')->requiresConfirmation()
                            ->before(function (Collection $records, Action $action): void {
                                if ($records->contains('name', 'Halted')) {
                                    Notification::make()->title('A halted project cannot be purged')->danger()->send();
                                    $action->halt();
                                }
                            })
                            ->action(fn (Collection $records) => $records->each->update(['status' => 'purged'])),
                    ])->label('More'),
                    DeleteBulkAction::make()->authorizeIndividualRecords(fn (Project $record): bool => $record->name !== 'Kept'),
                ]),
        ];
    }

    /**
     * The field actions form, also the schema its route's request composes its rules from.
     */
    public static function fieldActionsForm(): Form
    {
        return Form::make('/oriel-call-route')->schema([
            TextInput::make('code')->label('Code')
                ->prefixAction(Action::make('Clear note')->key('clear-note')->icon('x')->iconButton()->action(fn (Set $set) => $set('note', 'cleared')))
                ->suffixAction(Action::make('Generate note')->key('generate-note')->icon('sparkles')->iconButton()->action(fn (Set $set) => $set('note', 'generated')))
                ->hintAction(Action::make('Suggest note')->key('suggest-note')->action(fn (Set $set) => $set('note', 'suggested'))),
            Section::make('Note tools')
                ->headerActions([Action::make('Stamp note')->key('stamp-note')->color('gray')->action(fn (Set $set) => $set('note', 'stamped'))])
                ->schema([TextInput::make('note')->label('Note')]),
            // A closure reading the form's state through $get, which also hides it: a blank reference posted to its call answers 404.
            Section::make('Reference')
                ->headerActions([
                    Action::make('Check reference')->key('check-reference')->color('gray')
                        ->hidden(fn (Get $get): bool => ! $get->filled('reference'))
                        ->action(fn (Get $get) => Notification::make()->title('Reference '.$get->string('reference').' is free')->success()->send()),
                ])
                ->schema([TextInput::make('reference')->label('Reference')->required()->live()]),
        ])->fill(['reference' => 'ORI-7']);
    }
}
