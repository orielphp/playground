<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\WorkspaceSetting;
use Illuminate\Database\Seeder;

class WorkspaceSettingSeeder extends Seeder
{
    /**
     * Two workspaces with different owners. A refusal needs a positive control: a row the acting
     * reader does not own, or "the write refused" would pass with saving broken for everyone.
     */
    public function run(): void
    {
        $olive = User::query()->where('email', 'owner@example.com')->value('id');
        $ada = User::query()->where('email', 'ada@example.com')->value('id');

        WorkspaceSetting::create([
            'owner_id' => $olive,
            'name' => 'Design workspace',
            'notifications_enabled' => true,
            'visibility' => 'team',
            'seat_limit' => 25,
        ]);

        WorkspaceSetting::create([
            'owner_id' => $ada,
            'name' => 'Marketing workspace',
            'notifications_enabled' => false,
            'visibility' => 'private',
            'seat_limit' => 10,
        ]);
    }
}
