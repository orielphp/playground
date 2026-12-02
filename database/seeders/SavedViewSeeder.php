<?php

namespace Database\Seeders;

use App\Models\SavedView;
use App\Models\User;
use Illuminate\Database\Seeder;

class SavedViewSeeder extends Seeder
{
    /**
     * Four views on the members table, each making a claim provable:
     *
     * 1. "Admins only" filters by role and carries column state, so applying it visibly hides a column.
     * 2. "Unverified members" is the default, applied on arrival in place of session persistence.
     * 3. "Team-wide review" is shared and owned by another reader, the delete refusal's positive
     * control.
     * 4. "Legacy scoring view" is drifted on purpose: its stored sort names a `score` column the
     * table lacks, so the drift contract has something real to report.
     */
    public function run(): void
    {
        $olive = User::query()->where('email', 'owner@example.com')->value('id');
        $ada = User::query()->where('email', 'ada@example.com')->value('id');

        SavedView::create([
            'table_key' => 'members',
            'user_id' => $olive,
            'label' => 'Admins only',
            // A role filter rather than a sort, because `role` is not sortable() here:
            // `sort=-role` would drift a second view, and only one is meant to.
            'parameters' => ['filter' => ['role' => ['values' => ['admin']]], 'sort' => 'name', 'per_page' => '10'],
            // The reader's layout travelling with the view, visibly different: Role is hidden and
            // Registered moves ahead of Email. `avatar` leads because it is fixed() and pinned to
            // the start edge however it is stored.
            'columns' => [
                'order' => ['avatar', 'name', 'created_at', 'email', 'role', 'subscribed'],
                'hidden' => ['role'],
            ],
            'is_default' => false,
            'shared' => false,
        ]);

        SavedView::create([
            'table_key' => 'members',
            'user_id' => $olive,
            'label' => 'Unverified members',
            'parameters' => ['filter' => ['verified' => ['value' => '0']], 'per_page' => '10'],
            'is_default' => true,
            'shared' => false,
        ]);

        SavedView::create([
            'table_key' => 'members',
            'user_id' => $ada,
            'label' => 'Team-wide review',
            'parameters' => ['sort' => 'name', 'per_page' => '25'],
            'is_default' => false,
            'shared' => true,
        ]);

        SavedView::create([
            'table_key' => 'members',
            'user_id' => $olive,
            'label' => 'Legacy scoring view',
            // `score` is not a column on this table: the schema drift a stored view cannot prevent
            // and the drift contract answers for.
            'parameters' => ['sort' => '-score', 'per_page' => '10'],
            'is_default' => false,
            'shared' => false,
        ]);
    }
}
