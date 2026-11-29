<?php

namespace App\Resources\Shop\Pages;

use App\Enums\OrderStatus;
use App\Models\Shop\Order;
use App\Resources\Shop\OrderResource;
use App\Resources\Shop\RelationManagers\OrderPaymentsRelationManager;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\RestoreAction;

class EditOrder extends EditRecord
{
    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $record = ['record' => $this->order()];

        return [
            ReplicateAction::make()
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading("Replicate {$this->order()->number}")
                ->modalSubmitActionLabel('Replicate')
                // Oriel refuses a refused reader on call (403); v5 hides the button, so it asks the same ability to draw it.
                ->visible(fn (Order $record): bool => PolicyCheck::allows('replicate', $record))
                ->excludeAttributes(['id', 'number', 'status', 'created_at', 'updated_at', 'deleted_at'])
                ->mutateRecordDataUsing(function (array $data): array {
                    $data['number'] = 'OR-'.now()->format('Ymd').'-'.strtoupper(substr(uniqid(), -5));
                    $data['status'] = OrderStatus::New;

                    return $data;
                }),
            DeleteAction::make()->action(OrderResource::routeUrl('destroy', $record))->modalHeading("Delete {$this->order()->number}"),
            RestoreAction::make()->action(OrderResource::routeUrl('restore', $record)),
            ForceDeleteAction::make()->action(OrderResource::routeUrl('forceDelete', $record)),
        ];
    }

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            ...parent::content(),
            Region::make(OrderPaymentsRelationManager::getQueryStringIdentifier()),
        ];
    }

    /**
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [
            OrderPaymentsRelationManager::getQueryStringIdentifier() => fn (): array => [OrderPaymentsRelationManager::getDeclaredTable($this->order())],
        ];
    }

    private function order(): Order
    {
        /** @var Order $order */
        $order = $this->getRecord();

        return $order;
    }
}
