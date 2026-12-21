<?php

namespace App\Clusters;

use Oriel\Oriel\Clusters\Cluster;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;

/**
 * One cluster of three members: a plain page, a resource's list and a page in a group. The sidebar
 * lists the cluster once, each member draws its sub navigation, and `?position=` picks where it sits
 * (start, the default, end or top) so the browser test and the docs shots can show all three.
 */
class WorkspaceCluster extends Cluster
{
    protected static ?string $navigationLabel = 'Cluster demo';

    protected static ?string $clusterBreadcrumb = 'Workspace';

    protected static ?string $slug = 'workspace';

    protected static ?string $navigationIcon = 'layers';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 510;

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::tryFrom(request()->string('position')->toString()) ?? SubNavigationPosition::Start;
    }
}
