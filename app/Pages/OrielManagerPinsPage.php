<?php

namespace App\Pages;

use App\Models\Project;
use App\Resources\RelationManagers\TasksRelationManager;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Support\DeferredRegion;

/**
 * One relation manager's table carrying three features that were built for ordinary tables: saved
 * views, the stacked mobile layout and a deferred region. A manager's table is an ordinary Table,
 * so each must work with no manager code, and this page is where a test proves it.
 */
class OrielManagerPinsPage extends Page
{
    protected static ?string $title = 'Oriel Manager Pins';

    /** A deferred table's region carries the table's query string identity, which a manager chooses. */
    public const string REGION = 'tasks';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('A manager table, three features')->level(1),

            Region::make(self::REGION)->skeleton(height: '20rem', lines: 5),
        ];
    }

    /**
     * @return array<string, DeferredRegion>
     */
    protected function regions(): array
    {
        $project = Project::query()->whereKey($this->request()->route('project'))->firstOrFail();

        return [
            self::REGION => DeferredRegion::make(fn (): array => [self::table($project)]),
        ];
    }

    public static function table(Project $project): Table
    {
        // The region defers the whole table already, so the manager's own lazy load stays off.
        return TasksRelationManager::getTable($project, readOnly: true)
            ->deferLoading(false)
            ->stackedOnMobile()
            ->savedViews([
                SavedView::make('open', 'Open tasks')->parameters(['filter' => ['done' => ['value' => '0']]]),
                SavedView::make('done', 'Done tasks')->parameters(['filter' => ['done' => ['value' => '1']]]),
            ]);
    }
}
