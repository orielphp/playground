<?php

namespace App\Resources;

use App\Clusters\WorkspaceCluster;
use App\Models\Label;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/** A resource in the Workspace cluster: registered with no prefix, it sits at /workspace/labels. */
class WorkspaceLabelResource extends Resource
{
    protected static ?string $model = Label::class;

    protected static ?string $cluster = WorkspaceCluster::class;

    protected static ?string $slug = 'labels';

    protected static ?int $navigationSort = 2;

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(Label::query())
            ->recordTitleAttribute('name')
            ->columns([TextColumn::make('name')->searchable()]);
    }
}
