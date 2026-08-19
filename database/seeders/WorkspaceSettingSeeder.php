<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\WorkspaceSetting;
use Illuminate\Database\Seeder;

class WorkspaceSettingSeeder extends Seeder
{
    /**
     * Two workspaces with DIFFERENT owners (ADR-0068 D5).
     *
     * The second one is not decoration. A refusal assertion needs a positive
     * control (the project doctrine's own line), and the control here has to be a
     * row the acting reader does not own: without it, "the write refused" passes
     * just as happily when saving is broken for everyone.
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
