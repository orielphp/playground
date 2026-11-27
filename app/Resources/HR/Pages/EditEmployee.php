<?php

namespace App\Resources\HR\Pages;

use App\Models\HR\Employee;
use App\Resources\HR\EmployeeResource;
use App\Resources\HR\RelationManagers\EmployeeLeaveRequestsRelationManager;
use App\Resources\HR\RelationManagers\EmployeeTimesheetsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

/** The demo's EditEmployee: Delete, Restore and Force delete in the header, and two read only managers as tabs below the form. */
class EditEmployee extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $record = ['record' => $this->employee()];

        return [
            DeleteAction::make()->action(EmployeeResource::routeUrl('destroy', $record))->modalIcon('trash-2')->modalHeading("Delete {$this->employee()->name}"),
            RestoreAction::make()->action(EmployeeResource::routeUrl('restore', $record)),
            ForceDeleteAction::make()->action(EmployeeResource::routeUrl('forceDelete', $record)),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            // shortcut: the demo's managers lazy load as they scroll into view ("Loading..."), these draw with the page; Oriel's isLazyLoaded fetches the rows after the page paints instead, and adopting it waits on managers turning lazy by default (ADR-0162).
            Tabs::make('Relations')
                ->persistTabInQueryString('relation')
                ->tabs([
                    Tab::make(EmployeeTimesheetsRelationManager::getTitle())->schema([Region::make(EmployeeTimesheetsRelationManager::getQueryStringIdentifier())]),
                    Tab::make(EmployeeLeaveRequestsRelationManager::getTitle())->schema([Region::make(EmployeeLeaveRequestsRelationManager::getQueryStringIdentifier())]),
                ]),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            EmployeeTimesheetsRelationManager::getQueryStringIdentifier() => fn (): array => [EmployeeTimesheetsRelationManager::getDeclaredTable($this->employee())],
            EmployeeLeaveRequestsRelationManager::getQueryStringIdentifier() => fn (): array => [EmployeeLeaveRequestsRelationManager::getDeclaredTable($this->employee())],
        ];
    }

    private function employee(): Employee
    {
        /** @var Employee $employee */
        $employee = $this->getRecord();

        return $employee;
    }
}
