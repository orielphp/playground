<?php

namespace App\Http\Controllers\Shop;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Resources\Shop\OrderResource;
use App\Resources\Shop\ProductResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Actions\MountedItem;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;

/**
 * The orders table's own routes: the status actions of each row, the replicate in the edit header,
 * the bulk delete, and the two item actions of the order items repeater. Each status action
 * refuses an order not in the status its button is drawn for, and asks the resource's `update`.
 */
class OrderActionsController extends Controller
{
    public function process(Order $order): RedirectResponse
    {
        $this->move($order, [OrderStatus::New], OrderStatus::Processing);

        Notification::make()->title('Order is now processing')->success()->send();

        return back();
    }

    public function ship(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:20000']]);
        $notify = (bool) (OrderResource::shipAction()->argumentsFromRequest($request)['notify'] ?? false);

        // The demo writes the shipping notes over the order's notes; a blank note keeps them.
        $this->move($order, [OrderStatus::Processing], OrderStatus::Shipped, filled($data['notes'] ?? null) ? ['notes' => $data['notes']] : []);

        Notification::make()->title($notify ? 'Order shipped & customer notified' : 'Order shipped')->success()->send();

        return back();
    }

    public function deliver(Order $order): RedirectResponse
    {
        $this->move($order, [OrderStatus::Shipped], OrderStatus::Delivered);

        Notification::make()->title('Order marked as delivered')->success()->send();

        return back();
    }

    public function cancel(Order $order): RedirectResponse
    {
        $this->move($order, [OrderStatus::New, OrderStatus::Processing], OrderStatus::Cancelled);

        Notification::make()->title('Order cancelled')->danger()->send();

        return back();
    }

    /** The demo's ReplicateAction: the order alone, under a new number, as New and never trashed. */
    public function replicate(Order $order): RedirectResponse
    {
        OrderResource::authorizeMutation('replicate', $order);

        $order->replicate(['number', 'status', 'deleted_at'])->fill([
            'number' => 'OR-'.now()->format('Ymd').'-'.strtoupper(substr(uniqid(), -5)),
            'status' => OrderStatus::New,
        ])->save();

        Notification::make()->title('Replicated')->success()->send();

        return back();
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        OrderResource::authorizeMutation('deleteAny');

        $count = Order::query()->whereKey(OrderResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 order deleted|:count orders deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }

    /** A toast linking to the row's product, the stand in for the demo's url() item action. */
    public function openProduct(Request $request): JsonResponse
    {
        $item = MountedItem::fromRequestOrFail($request, OrderResource::itemsRepeater());
        $product = Product::query()->whereKey($item->getRawItemState()['product_id'] ?? null)->first();

        $notification = $product === null
            ? Notification::make()->title('Choose a product first')->warning()
            : Notification::make()
                ->title($product->name)
                ->info()
                ->actions([Action::make('Open product')->url(ProductResource::getUrl('edit', ['record' => $product]))->openUrlInNewTab()]);

        return response()->json(['oriel' => ['notifications' => [$notification->toArray()]]]);
    }

    /** The demo's Reset: every item leaves the form, and nothing is stored until the form is saved. */
    public function resetItems(Request $request): JsonResponse
    {
        $item = MountedItem::fromRequestOrFail($request, OrderResource::itemsRepeater());

        return response()->json(['state' => $item->fillState([])]);
    }

    /**
     * @param  list<OrderStatus>  $from
     * @param  array<string, mixed>  $attributes
     */
    private function move(Order $order, array $from, OrderStatus $to, array $attributes = []): void
    {
        OrderResource::authorizeMutation('update', $order);

        abort_unless(in_array($order->status, $from, true), 409, "The order is {$order->status->getLabel()}.");

        $order->update(['status' => $to, ...$attributes]);
    }
}
