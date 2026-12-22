<?php

namespace App\Pages;

use App\Models\Project;
use App\Resources\RelationManagers\PickerCollaboratorsRelationManager;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;

/** A project's collaborators, attached by choosing the person from a table. */
class OrielAttachPickerPage extends Page
{
    protected static ?string $title = 'Oriel Attach Picker';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $project = Project::query()->whereKey($this->request()->route('project'))->firstOrFail();

        return [
            Heading::make('Attach from a table')->level(1),
            PickerCollaboratorsRelationManager::getTable($project),
        ];
    }
}
