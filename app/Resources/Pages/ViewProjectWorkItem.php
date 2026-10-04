<?php

namespace App\Resources\Pages;

use App\Resources\ProjectWorkItemResource;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\RecordNavigation;

/** Previous and next stay inside the parent's own set: the table is the nested, parent-scoped one. */
class ViewProjectWorkItem extends ViewRecord
{
    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $base = parent::content();
        $header = array_shift($base);

        return [
            $header,
            RecordNavigation::make()
                ->table(ProjectWorkItemResource::getTable())
                ->record((string) $this->getRecord()->getKey())
                ->url(fn (string $key): string => ProjectWorkItemResource::getUrl('view', ['record' => $key])),
            ...$base,
        ];
    }
}
