<?php

namespace App\Pages;

use App\Tables\NotificationsTable;
use Illuminate\Notifications\DatabaseNotification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

/**
 * One notification, read only (ADR-0034 L1 demo).
 *
 * This page exists because columns-layout mode gave the inbox row an anchor,
 * and an anchor needs somewhere to go. It deliberately does NOT mark the
 * notification read: the index page's original note that "marking a
 * notification read by looking at it makes reading destructive by accident"
 * was right, and it still holds. Opening a notification shows it; the bulk
 * action and the toolbar action are still the only two things that write.
 *
 * THE SECURITY BOUNDARY IS UNCHANGED AND IS THE WHOLE POINT OF resolve(). The
 * lookup runs through NotificationsTable::query(), the same scoped relation the
 * index reads, so a guessed id belonging to another notifiable 404s rather than
 * rendering. Reaching for DatabaseNotification::findOrFail() here would have
 * opened a read path around the boundary every other surface respects, which is
 * exactly the kind of hole a detail page tends to introduce.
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

        return [
            Section::make(is_string($data['title'] ?? null) ? $data['title'] : 'Notification')
                ->description($notification->read_at === null ? 'Unread' : 'Read '.$notification->read_at->diffForHumans())
                ->schema(array_values(array_filter([
                    is_string($body) ? Text::make($body) : null,
                    is_string($status) ? Text::make('Status: '.ucfirst($status)) : null,
                    Text::make('Received '.$notification->created_at?->diffForHumans()),
                ]))),
        ];
    }

    /**
     * Scoped resolution. The route parameter is a raw id rather than a bound
     * model precisely so this cannot be bypassed: binding would resolve against
     * the whole notifications table before this page ever ran.
     */
    private function resolve(): DatabaseNotification
    {
        /** @var string $id */
        $id = $this->request()->route('notification');

        return NotificationsTable::query()->findOrFail($id);
    }
}
