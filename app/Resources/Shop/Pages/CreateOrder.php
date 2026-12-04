<?php

namespace App\Resources\Shop\Pages;

use App\Models\Shop\Customer;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Resources\Shop\OrderResource;
use App\Support\DemoNotifiable;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Schema\Components\Action;

/** The demo's CreateOrder: a "New order" database notification to the reader once the order and its items are saved. */
class CreateOrder extends CreateRecord
{
    /** The wizard's customer and product selects read both tables, so a reader refused either cannot use the page (the Shop dashboard asks the same). Its store route answers 403 with it. */
    public static function canAccess(): bool
    {
        return PolicyCheck::allows('viewAny', Customer::class) && PolicyCheck::allows('viewAny', Product::class);
    }

    protected function afterCreate(): void
    {
        /** @var Order $order */
        $order = $this->record;

        $recipient = DemoNotifiable::current();

        if ($recipient === null) {
            return;
        }

        Notification::make()
            ->title('New order')
            ->icon('shopping-bag')
            ->body("{$order->customer?->name} ordered {$order->orderItems()->count()} products.")
            ->actions([
                Action::make('View')->url(OrderResource::getUrl('edit', ['record' => $order])),
            ])
            ->sendToDatabase($recipient);
    }
}
