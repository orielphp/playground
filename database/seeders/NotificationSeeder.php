<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\DemoNotifiable;
use Illuminate\Database\Seeder;
use Oriel\Oriel\Notifications\Notification;

/**
 * A realistic unread/read mix for the notifications reader, written through sendToDatabase()
 * rather than raw rows, so a payload change that broke the writer breaks here first. A second
 * notifiable is seeded on purpose: it never appears on the demo page, which the feature suite
 * pins, since the shared `notifications` table is where an unscoped query leaks.
 */
class NotificationSeeder extends Seeder
{
    /** @var list<array{title: string, body: string|null, status: string|null, minutes: int, read: bool}> */
    private const array DEMO = [
        ['title' => 'Nightly backup finished', 'body' => '1,284 records archived to cold storage.', 'status' => 'success', 'minutes' => 12, 'read' => false],
        ['title' => 'Adapter drift detected', 'body' => 'Two vendored components use a variant the theme does not define.', 'status' => 'warning', 'minutes' => 95, 'read' => false],
        ['title' => 'Deployment failed', 'body' => 'The release job stopped at the migration step and rolled back.', 'status' => 'danger', 'minutes' => 260, 'read' => false],
        ['title' => 'New teammate joined', 'body' => 'Grace Hopper accepted the invitation to the Platform team.', 'status' => 'info', 'minutes' => 1_500, 'read' => true],
        ['title' => 'Invoice paid', 'body' => 'July invoice settled by bank transfer.', 'status' => 'success', 'minutes' => 3_100, 'read' => true],
        ['title' => 'Weekly digest', 'body' => null, 'status' => null, 'minutes' => 6_200, 'read' => true],
    ];

    public function run(): void
    {
        self::seedReader(DemoNotifiable::currentOrFail());

        // The other notifiable. Never rendered, and pinned never to be.
        $other = User::query()->where('email', '!=', DemoNotifiable::EMAIL)->oldest('id')->first();

        if ($other !== null) {
            Notification::make()->title('Not for the demo account')->danger()->sendToDatabase($other);
        }
    }

    /** The unread/read mix for one reader: the demo reader here, and the signed in demo account (DemoUserSeeder). */
    public static function seedReader(User $demo): void
    {
        foreach (self::DEMO as $entry) {
            $notification = Notification::make()->title($entry['title']);

            if ($entry['body'] !== null) {
                $notification->body($entry['body']);
            }

            // status() is not public on a Notification; the four named statuses
            // are the surface, exactly as in Filament.
            match ($entry['status']) {
                'success' => $notification->success(),
                'warning' => $notification->warning(),
                'danger' => $notification->danger(),
                'info' => $notification->info(),
                default => $notification,
            };

            $notification->sendToDatabase($demo);

            // The writer owns the payload; the age and the read stamp are the
            // seeder's business, so they are applied to the row afterwards. The
            // row is found by its own title through the JSON arrow form, since
            // several rows are written within the same second and "latest" would
            // be ambiguous.
            $row = $demo->notifications()->where('data->title', $entry['title'])->first();

            $row?->forceFill([
                'created_at' => now()->subMinutes($entry['minutes']),
                'updated_at' => now()->subMinutes($entry['minutes']),
                'read_at' => $entry['read'] ? now()->subMinutes($entry['minutes'] - 5) : null,
            ])->save();
        }
    }
}
