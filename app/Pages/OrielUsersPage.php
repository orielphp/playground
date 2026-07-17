<?php

namespace App\Pages;

use App\Models\User;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

class OrielUsersPage extends Page
{
    protected static ?string $title = 'Oriel Users';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        // The "New user" toolbar modal declares no prefill (ADR-0018 amendment
        // A2), so it opens instantly on its schema defaults and fires no fetch.
        // There is nothing to serve on wantsJson here any more: the empty-defaults
        // route the always-fetch behaviour needed is gone.
        $table = Table::make('users')
            ->query(User::query())
            ->columns([
                TextColumn::make('name')->label('Name')->sortable()->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Role'),
                TextColumn::make('created_at')->label('Registered')
                    ->formatStateUsing(fn ($state) => $state->diffForHumans())
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member']),
            ])
            ->recordUrl(fn (User $user) => route('oriel-users.show', $user, absolute: false))
            ->recordActions([
                ActionGroup::make([
                    Action::make('Edit')
                        ->action('/oriel-users/{key}')
                        ->method('put')
                        ->modalHeading('Edit user')
                        ->modalSubmitActionLabel('Save changes')
                        // Prefill the row's values from the show route on open
                        // (ADR-0018 amendment A2); the bare marker reuses the
                        // action url, content-negotiated to JSON.
                        ->prefill()
                        ->schema([
                            TextInput::make('name')->label('Name')->required(),
                            TextInput::make('email')->label('Email')->required(),
                            Select::make('role')->label('Role')->options(['admin' => 'Admin', 'member' => 'Member']),
                        ]),
                    Action::make('Send reminder')->action('/oriel-users/{key}/remind'),
                    ActionGroup::make([
                        Action::make('Deactivate')
                            ->action('/oriel-users/{key}/deactivate')
                            ->color('danger')
                            ->requiresConfirmation()
                            ->modalHeading('Deactivate this user?')
                            ->modalDescription('They will lose access until an administrator reactivates them.')
                            ->modalSubmitActionLabel('Yes, deactivate')
                            ->modalCancelActionLabel('Keep active'),
                    ])->label('Danger zone'),
                ]),
            ])
            ->toolbarActions([
                // A plain toolbar action, always visible: a modal-mode create form
                // that closes the CRUD loop (ADR-0019 D1). Role options come from a
                // closure to exercise ADR-0017 serialization-time closures.
                Action::make('New user')
                    ->action(route('oriel-users.store', absolute: false))
                    ->modalHeading('New user')
                    ->modalSubmitActionLabel('Create user')
                    ->schema([
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('email')->label('Email')->required(),
                        Select::make('role')->label('Role')->options(fn () => ['admin' => 'Admin', 'member' => 'Member'])->default('member'),
                    ]),
                // ADR-0021 D-demo: a second, additive create action proving
                // keepOpen() (the renderer resets the form instead of closing the
                // modal on success). "New user" above stays close-on-success by
                // default so its existing regression coverage is untouched; this
                // one demos the create-another loop side by side with it.
                Action::make('Quick add')
                    ->action(route('oriel-users.store', absolute: false))
                    ->modalHeading('Quick add user')
                    ->modalSubmitActionLabel('Create another')
                    ->keepOpen()
                    ->schema([
                        TextInput::make('name')->label('Name')->required(),
                        TextInput::make('email')->label('Email')->required(),
                        Select::make('role')->label('Role')->options(fn () => ['admin' => 'Admin', 'member' => 'Member'])->default('member'),
                    ]),
                // A bulk action, revealed once a row is selected: it posts the
                // selected keys to a route that validates every one (ADR-0019 D7).
                BulkAction::make('Deactivate selected')
                    ->action(route('oriel-users.bulk-deactivate', absolute: false))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Deactivate selected users?')
                    ->modalDescription('This will deactivate the :count selected users. This is a demo, so no change is saved.')
                    ->modalSubmitActionLabel('Deactivate')
                    ->modalCancelActionLabel('Keep active'),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No users yet')
            ->emptyStateDescription('Seed the database to see the table in action.');

        return [
            Heading::make('Users')->level(1),
            $table,
        ];
    }
}
