<?php

namespace App\Pages;

use App\Clusters\WorkspaceCluster;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/** A plain page in the Workspace cluster: the cluster's sub navigation draws around its content. */
class WorkspaceOverviewPage extends Page
{
    use InteractsWithHeader;

    protected static ?string $cluster = WorkspaceCluster::class;

    protected static ?string $title = 'Overview';

    protected static ?int $navigationSort = 1;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return $this->withHeader([
            Section::make('Overview')->schema([
                Text::make('This page, the labels list and the About page share one sidebar item and one sub navigation.'),
            ]),
        ]);
    }
}
