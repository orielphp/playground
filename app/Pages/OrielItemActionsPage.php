<?php

namespace App\Pages;

use Illuminate\Support\Arr;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;
use Oriel\Oriel\Schema\Components\Section;

class OrielItemActionsPage extends Page
{
    protected static ?string $title = 'Oriel Item Actions';

    protected static ?string $navigationLabel = 'Item actions';

    protected static ?string $navigationIcon = 'text-cursor-input';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    /**
     * Actions drawn in every item of a repeater and a builder. Send invite is a closure run on the
     * page's call route with the form's state; the others post the list's rows and their own
     * position to a handler, which reads the item it was clicked in and may hand back the rows the
     * list should hold. Nothing is stored: the lists live in the form until it is submitted,
     * and the submit writes nothing.
     *
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Form::make(route('oriel-item-actions.store', absolute: false))
                ->submitLabel('Save')
                ->schema([
                    Section::make('Repeater')->schema([
                        self::members(),
                        self::tags(),
                        self::costs(),
                    ]),
                    Section::make('Builder')->schema([self::blocks()]),
                    Section::make('A fixed roster')
                        ->description('addable(false) and deletable(false): an item action can move a member but cannot add or remove one, and its answer is refused when it tries.')
                        ->schema([self::roster()]),
                ])
                ->fill([
                    'members' => [
                        ['email' => 'ada@example.test', 'role' => 'Owner'],
                        ['email' => 'grace@example.test', 'role' => 'Editor'],
                        ['email' => 'not-an-email', 'role' => 'Guest'],
                    ],
                    'tags' => ['alpha', 'beta', 'gamma'],
                    'costs' => [['item' => 'Venue', 'amount' => '1200'], ['item' => 'Catering', 'amount' => '800']],
                    'roster' => [['name' => 'Ada'], ['name' => 'Grace']],
                    'blocks' => [
                        ['type' => 'note', 'data' => ['text' => 'Kick-off notes']],
                        ['type' => 'note', 'data' => ['text' => 'Retro notes']],
                    ],
                ]),
        ];
    }

    /** The one declaration the page draws and every handler names as its field. */
    public static function members(): Repeater
    {
        return Repeater::make('members')
            ->label('Members')
            ->schema([
                TextInput::make('email')->label('Email address')->email()->required(),
                TextInput::make('role')->label('Role')->maxLength(20),
            ])
            ->extraItemActions([
                self::inviteAction(),
                self::suspendAction(),
                Action::make('Move to top')
                    ->key('move-to-top')
                    ->color('gray')
                    ->action(route('oriel-item-actions.top', absolute: false)),
                Action::make('Remove access')
                    ->key('remove-access')
                    ->color('danger')
                    ->action(route('oriel-item-actions.revoke', absolute: false))
                    ->requiresConfirmation()
                    ->modalHeading('Remove this member?')
                    ->modalDescription('The member leaves the list. Nothing is stored until the form is saved.')
                    ->modalSubmitActionLabel('Remove'),
            ]);
    }

    public static function inviteAction(): Action
    {
        return Action::make('Send invite')
            ->key('send-invite')
            ->color('gray')
            ->arguments(['subject' => 'Welcome aboard'])
            // v5's form: the closure runs on the page's call route and reads its item validated alone (ADR-0172).
            ->action(function (array $arguments, Repeater $component): void {
                $member = $component->getItemState($arguments['item']);

                Notification::make()->title('Invite sent')->body($arguments['subject'].': '.Arr::string($member, 'email'))->success()->send();
            });
    }

    /** A confirmed closure that halts for the owner, so the confirmation reopens over the reason (ADR-0170 amendment). */
    public static function suspendAction(): Action
    {
        return Action::make('Suspend')
            ->key('suspend')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Suspend this member?')
            ->modalDescription('Nothing is stored: the page only says who it would suspend.')
            ->modalSubmitActionLabel('Suspend')
            ->action(function (array $arguments, Repeater $component, Action $action): void {
                $member = $component->getItemState($arguments['item']);

                if (Arr::string($member, 'role') === 'Owner') {
                    Notification::make()->title('The owner cannot be suspended')->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Suspended')->body(Arr::string($member, 'email'))->success()->send();
            });
    }

    public static function tags(): Repeater
    {
        return Repeater::make('tags')
            ->label('Tags')
            ->simple(TextInput::make('tag')->label('Tag')->maxLength(12))
            ->extraItemActions([
                Action::make('Shout')->key('shout')->color('gray')->action(route('oriel-item-actions.shout', absolute: false)),
            ]);
    }

    public static function costs(): Repeater
    {
        return Repeater::make('costs')
            ->label('Costs')
            ->schema([
                TextInput::make('item')->label('Item')->required(),
                TextInput::make('amount')->label('Amount')->numeric()->required(),
            ])
            ->table([TableColumn::make('Item'), TableColumn::make('Amount')->alignment('end')->width('8rem')])
            ->extraItemActions([
                Action::make('Double')->key('double')->color('gray')->action(route('oriel-item-actions.double', absolute: false)),
            ]);
    }

    /** The flags hold on an item action's answer. */
    public static function roster(): Repeater
    {
        return Repeater::make('roster')
            ->label('Roster')
            ->schema([TextInput::make('name')->label('Name')->required()])
            ->addable(false)
            ->deletable(false)
            ->extraItemActions([
                Action::make('Copy')->key('roster-copy')->color('gray')->action(route('oriel-item-actions.roster-copy', absolute: false)),
                Action::make('Drop')->key('roster-drop')->color('gray')->action(route('oriel-item-actions.roster-drop', absolute: false)),
                Action::make('First')->key('roster-first')->color('gray')->action(route('oriel-item-actions.roster-first', absolute: false)),
            ]);
    }

    public static function blocks(): Builder
    {
        return Builder::make('blocks')
            ->label('Notes')
            ->blocks([Block::make('note')->label('Note')->schema([TextInput::make('text')->label('Text')->required()])])
            ->extraItemActions([
                Action::make('Pin to top')->key('pin-to-top')->color('gray')->action(route('oriel-item-actions.pin', absolute: false)),
            ]);
    }
}
