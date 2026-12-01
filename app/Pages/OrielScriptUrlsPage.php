<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Script urls the renderer refuses to follow or draw (core ADR-0008 amendment of 2026-12-01), each beside a hash link it follows.
 */
class OrielScriptUrlsPage extends Page
{
    protected static ?string $title = 'Oriel Script Urls';

    protected static ?string $navigationLabel = 'Script urls';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 300;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Url actions')->schema([
                Actions::make([
                    Action::make('Script action')->key('script-action')->color('gray')->url(" JavaScript:window.__ran = 'action'"),
                    Action::make('Safe action')->key('safe-action')->color('gray')->url('#action-followed'),
                    Action::make('Notify')->key('notify')->action(fn () => Notification::make()->title('Script link')->actions([
                        Action::make('Script button')->url("java\tscript:window.__ran = 'notification'"),
                        Action::make('Safe button')->url('#notification-followed'),
                    ])->persistent()->send()),
                ]),
            ]),
            Table::make('projects')
                ->query(Project::query()->orderBy('id')->limit(1))
                ->paginated(false)
                ->columns([
                    TextColumn::make('name')->label('Name')->url("javascript:window.__ran = 'column'"),
                    TextColumn::make('status')->label('Status')->url('#column-followed'),
                ]),
        ];
    }
}
