<?php

namespace App\Http\Controllers;

use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Schema\Columns\TextColumn;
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
                TextColumn::make('created_at')->label('Registered')->dateTime('M j, Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member']),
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
