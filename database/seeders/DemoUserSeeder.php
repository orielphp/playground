<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The demo's one account (filamentphp/demo `DatabaseSeeder`, "Creating admin user..."), under an example.com address
 * rather than the demo's own, whose credentials the Sign in page fills in as the demo's does. The playground stays open to guests, so signing in is optional. Like the demo's
 * admin, the account has notifications of its own: the reader's mix here, and the Shop's "New order" ones (ShopSeeder).
 */
class DemoUserSeeder extends Seeder
{
    public const string NAME = 'Demo User';

    public const string EMAIL = 'demo@example.com';

    public const string PASSWORD = 'demo.Filament@2021!';

    public function run(): void
    {
        $user = User::query()->firstOrNew(['email' => self::EMAIL])->forceFill([
            'name' => self::NAME,
            'password' => self::PASSWORD,
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
        $user->save();

        if ($user->notifications()->where('data->title', '!=', 'New order')->doesntExist()) {
            NotificationSeeder::seedReader($user);
        }
    }
}
