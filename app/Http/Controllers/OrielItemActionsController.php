<?php

namespace App\Http\Controllers;

use App\Pages\OrielItemActionsPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Oriel\Oriel\Actions\MountedItem;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;

/**
 * The handlers of the item actions on /oriel-item-actions. Each names its field as the page
 * builds it and reads the item it was clicked in; the ones that change the list answer the rows
 * it should hold under `state`. Nothing is stored.
 */
class OrielItemActionsController extends Controller
{
    /** The read half: the item validated alone, so a broken member is painted on its own item. */
    public function invite(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::members());
        $email = Arr::string($this->row($item), 'email');
        $subject = Arr::string(OrielItemActionsPage::inviteAction()->argumentsFromRequest($request), 'subject', '');

        return $this->answer(Notification::make()->title('Invite sent')->body($subject.': '.$email)->success());
    }

    /** The write half, moving the item first. */
    public function top(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::members());

        return $this->answer(Notification::make()->title('Moved to the top')->success(), $item->fillState($this->movedFirst($item)));
    }

    /** The write half, dropping the item, after a confirmation on the client. */
    public function revoke(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::members());
        $rows = $item->getState();
        unset($rows[$item->getIndex()]);

        return $this->answer(Notification::make()->title('Member removed')->success(), $item->fillState(array_values($rows)));
    }

    /** A simple repeater's item is its value. */
    public function shout(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::tags());
        $rows = $item->getState();
        $tag = $item->getItemState();

        abort_unless(is_string($tag), 409, 'A tag is a string.');

        $rows[$item->getIndex()] = mb_strtoupper($tag);

        return $this->answer(Notification::make()->title('Shouted')->success(), $item->fillState($rows));
    }

    /** A table row, validated and rewritten. */
    public function double(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::costs());
        $rows = $item->getState();
        $row = $this->row($item);
        $amount = $row['amount'] ?? null;

        abort_unless(is_numeric($amount), 409, 'An amount is a number.');

        $rows[$item->getIndex()] = [...$row, 'amount' => (string) ($amount * 2)];

        return $this->answer(Notification::make()->title('Doubled')->success(), $item->fillState($rows));
    }

    /** The item duplicated: the roster is not addable, so the answer is refused. */
    public function rosterCopy(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::roster());
        $rows = $item->getState();
        array_splice($rows, $item->getIndex() + 1, 0, [$rows[$item->getIndex()]]);

        return $this->answer(Notification::make()->title('Copied')->success(), $item->fillState($rows));
    }

    /** The item dropped: the roster is not deletable, so the answer is refused. */
    public function rosterDrop(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::roster());
        $rows = $item->getState();
        unset($rows[$item->getIndex()]);

        return $this->answer(Notification::make()->title('Dropped')->success(), $item->fillState(array_values($rows)));
    }

    /** The item moved first: neither flag is touched, so the answer is kept. */
    public function rosterFirst(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::roster());

        return $this->answer(Notification::make()->title('Moved first')->success(), $item->fillState($this->movedFirst($item)));
    }

    /** A builder block, moved first. */
    public function pin(Request $request): JsonResponse
    {
        $item = $this->item($request, OrielItemActionsPage::blocks());

        return $this->answer(Notification::make()->title('Pinned')->success(), $item->fillState($this->movedFirst($item)));
    }

    private function item(Request $request, Repeater|Builder $field): MountedItem
    {
        $item = MountedItem::fromRequest($request, $field);

        abort_if($item === null, 409, 'An item action runs from inside an item of its list.');

        return $item;
    }

    /** @return array<array-key, mixed> */
    private function row(MountedItem $item): array
    {
        $row = $item->getItemState();

        abort_unless(is_array($row), 409, 'A row is a list of fields.');

        return $row;
    }

    /** @return list<mixed> */
    private function movedFirst(MountedItem $item): array
    {
        $rows = $item->getState();
        $moved = array_splice($rows, $item->getIndex(), 1);

        return [...$moved, ...$rows];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function answer(Notification $notification, array $state = []): JsonResponse
    {
        return response()->json([
            ...($state === [] ? [] : ['state' => $state]),
            'oriel' => ['notifications' => [$notification->toArray()]],
        ]);
    }
}
