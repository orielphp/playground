<?php

namespace App\Pages;

use App\Clusters\WorkspaceCluster;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/** A second plain member, in a group of its own, to show a grouped cluster sub navigation. */
class WorkspaceAboutPage extends Page
{
    use InteractsWithHeader;

    protected static ?string $cluster = WorkspaceCluster::class;

    protected static ?string $title = 'About';

    protected static ?string $navigationGroup = 'Help';

    protected static ?int $navigationSort = 3;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return $this->withHeader([
            Section::make('About')->schema([
                Text::make('A member in a group: the cluster draws its groups as a sub navigation does anywhere.'),
            ]),
        ]);
    }
}
