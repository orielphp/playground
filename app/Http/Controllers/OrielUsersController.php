<?php

namespace App\Http\Controllers;

use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\Filters\SelectFilter;

class OrielUsersController extends Controller
{
    public function __invoke(): Response
    {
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
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No users yet')
            ->emptyStateDescription('Seed the database to see the table in action.');

        $envelope = Envelope::make(
            Stack::make()
                ->gap(6)
                ->schema([
                    Heading::make('Users')->level(1),
                    $table,
                ]),
        );

        return Inertia::render('OrielUsers', ['envelope' => $envelope]);
    }
}
