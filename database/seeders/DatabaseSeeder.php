<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(UserSeeder::class);
        $this->call(ProjectSeeder::class);
        $this->call(NotificationSeeder::class);
        $this->call(WorkspaceSettingSeeder::class);
        $this->call(SavedViewSeeder::class);

        // The demo's account and the shop, HR and blog (thousands of rows); tests that need them seed them themselves.
        if (! app()->runningUnitTests()) {
            $this->call(DemoUserSeeder::class);
            $this->call(ShopSeeder::class);
            $this->call(HrSeeder::class);
            $this->call(HrProjectsSeeder::class);
            $this->call(BlogSeeder::class);
        }
    }
}
