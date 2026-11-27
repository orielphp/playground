<?php

namespace App\Resources\HR\Pages;

use App\Models\HR\Project;
use App\Resources\HR\ProjectResource;
use App\Resources\HR\RelationManagers\ProjectTasksRelationManager;
use App\Resources\HR\RelationManagers\ProjectTimesheetsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

/** The demo's EditProject: View, Delete, Restore and Force delete in the header, and the Tasks and Timesheets managers as tabs below the form. */
class EditProject extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $record = ['record' => $this->project()];

        return [
            Action::make('View')->key('view')->color('gray')->url(ProjectResource::getUrl('view', $record)),
            DeleteAction::make()->action(ProjectResource::routeUrl('destroy', $record))->modalIcon('trash-2')->modalHeading("Delete {$this->project()->name}"),
            RestoreAction::make()->action(ProjectResource::routeUrl('restore', $record)),
            ForceDeleteAction::make()->action(ProjectResource::routeUrl('forceDelete', $record)),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [...parent::content(), ...self::managerTabs()];
    }

    /**
     * The managers as tabs below the record, shared with the view page.
     *
     * @return list<Component>
     */
    public static function managerTabs(): array
    {
        return [
            Tabs::make('Relations')
                ->persistTabInQueryString('relation')
                ->tabs([
                    Tab::make(ProjectTasksRelationManager::getTitle())->schema([Region::make(ProjectTasksRelationManager::getQueryStringIdentifier())]),
                    Tab::make(ProjectTimesheetsRelationManager::getTitle())->schema([Region::make(ProjectTimesheetsRelationManager::getQueryStringIdentifier())]),
                ]),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            ProjectTasksRelationManager::getQueryStringIdentifier() => fn (): array => [ProjectTasksRelationManager::editableTable($this->project())],
            ProjectTimesheetsRelationManager::getQueryStringIdentifier() => fn (): array => [ProjectTimesheetsRelationManager::getTable($this->project())],
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->getRecord();

        return $project;
    }
}
