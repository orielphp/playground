<?php

namespace App\Pages;

use App\Tables\NotificationsTable;
use Illuminate\Notifications\DatabaseNotification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/**
 * One notification, read only, the target of the inbox row's anchor. Opening it does not mark it
 * read, since reading must not write by accident; the bulk and toolbar actions are the only
 * writers.
 *
 * resolve() is the security boundary: the lookup runs through NotificationsTable::query(), the
 * scoped relation the index reads, so another notifiable's id 404s.
 * DatabaseNotification::findOrFail() would open a read path around that boundary.
 */
class OrielNotificationPage extends Page
{
    protected static ?string $title = 'Notification';

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $notification = $this->resolve();
        /** @var array<string, mixed> $data */
        $data = $notification->data;

        $body = $data['body'] ?? null;
        $status = $data['status'] ?? null;

        // A finished export's files, stored as data: a stored notification carries no actions, so
        // the reader draws its own.
        $downloads = array_values(array_filter(
            is_array($data['downloads'] ?? null) ? $data['downloads'] : [],
            static fn (mixed $download): bool => is_array($download) && is_string($download['label'] ?? null) && is_string($download['url'] ?? null),
        ));

        return [
            Section::make(is_string($data['title'] ?? null) ? $data['title'] : 'Notification')
                ->description($notification->read_at === null ? 'Unread' : 'Read '.$notification->read_at->diffForHumans())
                ->schema(array_values(array_filter([
                    is_string($body) ? Text::make($body) : null,
                    is_string($status) ? Text::make('Status: '.ucfirst($status)) : null,
                    Text::make('Received '.$notification->created_at?->diffForHumans()),
                    $downloads === [] ? null : Flex::make(array_map(
                        static fn (array $download): Action => Action::make($download['label'])->url($download['url'])->openUrlInNewTab()->color('gray')->grow(false),
                        $downloads,
                    ))->grow(false),
                ]))),
        ];
    }

    /**
     * Scoped resolution. The route parameter is a raw id rather than a bound model, because
     * binding would resolve against the whole notifications table before this page ran.
     */
    private function resolve(): DatabaseNotification
    {
        /** @var string $id */
        $id = $this->request()->route('notification');

        return NotificationsTable::query()->findOrFail($id);
    }
}
