<?php

namespace App\Pages;

use App\Models\Project;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Support\DeferredRegion;

/**
 * Two visible-triggered regions, both in view on arrival so neither waits for a scroll. The
 * workspace one reads the lowest workspace row with firstOrFail(), so with none it throws: a real
 * failure on a real page, as the interplay page's save region fails, rather than a switch that
 * makes a region fail on demand.
 */
class OrielVisibleRegionsPage extends Page
{
    protected static ?string $title = 'Oriel Visible Regions';

    protected static ?string $navigationLabel = 'Visible regions';

    protected static ?string $navigationIcon = 'panels-top-left';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 400;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Heading::make('Visible regions')->level(1),

            Section::make('Workspace')->schema([Region::make('workspace')->skeleton(lines: 2)]),

            Section::make('Projects')->schema([Region::make('projects')->skeleton(lines: 2)]),
        ];
    }

    /**
     * @return array<string, DeferredRegion>
     */
    protected function regions(): array
    {
        return [
            'workspace' => DeferredRegion::make(fn (): array => [
                Text::make(OrielWorkspaceSettingsPage::setting()->name),
            ])->whenVisible(),

            'projects' => DeferredRegion::make(fn (): array => [
                Text::make('Projects: '.Project::query()->count()),
            ])->whenVisible(),
        ];
    }
}
