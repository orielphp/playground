<?php

namespace App\Pages;

use App\Models\User;
use App\Resources\RelationManagers\OwnedProjectsRelationManager;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Text;

/**
 * A relation manager over a soft deleting model: the owner's projects with the trashed filter, and
 * restore and force delete, one at a time and in bulk, through the manager's own routes.
 */
class OrielOwnedProjectsPage extends Page
{
    protected static ?string $title = 'Oriel Owned Projects';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $user = User::query()->whereKey($this->request()->route('user'))->firstOrFail();

        return [
            Heading::make($user->name.'\'s projects')->level(1),

            Text::make('Switch the trashed filter to see deleted projects. Restore and Force delete act through this user\'s own relation, so another owner\'s project cannot be reached from here.'),

            OwnedProjectsRelationManager::editableTable($user),
        ];
    }
}
