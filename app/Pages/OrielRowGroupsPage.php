<?php

namespace App\Pages;

use App\Models\Project;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/**
 * A menu that hides itself for one row, holding a member that reads nothing from the row. The
 * member's modal has a live field, so it re-evaluates on the server, and the server refuses that
 * round trip for a row the menu hides as it would a member that read the record.
 */
class OrielRowGroupsPage extends Page
{
    protected static ?string $title = 'Oriel Row Groups';

    protected static ?string $navigationLabel = 'Row groups';

    protected static ?string $navigationIcon = 'table-properties';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 100;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('A menu hidden for some rows')->level(1),

            Text::make('Only active projects draw the Quick note menu. Its action reads nothing from the row, and a request that names a finished project is still refused.'),

            Table::make('projects')
                ->query(Project::query())
                ->columns([
                    TextColumn::make('name')->label('Project')->sortable(),
                    TextColumn::make('status')->label('Status')->badge(),
                ])
                ->recordActions([
                    ActionGroup::make([
                        Action::make('Quick note')
                            ->key('quick-note')
                            ->action('/oriel-row-groups/{key}/note')
                            ->schema([
                                TextInput::make('note')->label('Note')->live()->afterStateUpdated(fn (): null => null),
                            ]),
                        // A url read off the row's record rather than its key, resolved per row.
                        Action::make('Highlight')
                            ->key('highlight')
                            ->url(fn (Project $record): string => '/oriel-row-groups?highlight='.Str::slug($record->name)),
                    ])
                        ->key('note-menu')
                        ->label('Notes')
                        ->visible(fn (Project $record): bool => $record->status === 'active'),
                ])
                ->paginationPageOptions([5, 10])
                ->defaultPaginationPageOption(10),
        ];
    }
}
