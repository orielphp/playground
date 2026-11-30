<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The demo's one account (filamentphp/demo `DatabaseSeeder`, "Creating admin user..."), whose credentials the Sign in
 * page fills in as the demo's does. The playground stays open to guests, so signing in is optional.
 */
class DemoUserSeeder extends Seeder
{
    public const string NAME = 'Demo User';

    public const string EMAIL = 'admin@filamentphp.com';

    public const string PASSWORD = 'demo.Filament@2021!';

    public function run(): void
    {
        User::query()->firstOrNew(['email' => self::EMAIL])->forceFill([
            'name' => self::NAME,
            'password' => self::PASSWORD,
            'role' => 'admin',
            'email_verified_at' => now(),
        ])->save();
    }
}
