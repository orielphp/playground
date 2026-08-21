<?php

namespace Database\Seeders;

use App\Models\SavedView;
use App\Models\User;
use Illuminate\Database\Seeder;

class SavedViewSeeder extends Seeder
{
    /**
     * Four views on the members table, and none of them is decoration (ADR-0069 D6).
     *
     * Each one exists to make a specific claim provable, and two of them are the
     * positive controls the other two need:
     *
     *  1. "Admins first" carries COLUMN STATE, so D3's unification is visible
     *     rather than merely serialized: applying it hides a column.
     *  2. "Unverified members" is the DEFAULT, which is what ships in place of
     *     session persistence (D5): it applies on arrival with no ceremony.
     *  3. "Team-wide review" is owned by a DIFFERENT reader and shared, which is
     *     the positive control for the authorization refusal on the ADR-0068 D5
     *     precedent. Without a row the acting reader does not own, "the delete
     *     refused" would pass just as happily on a delete that never worked.
     *  4. "Legacy scoring view" is DRIFTED ON PURPOSE: its stored sort names a
     *     `score` column the members table does not have. It is what gives the D2
     *     drift contract something real to report, and it is the stage for the
     *     mutation check.
     */
    public function run(): void
    {
        $olive = User::query()->where('email', 'owner@example.com')->value('id');
        $ada = User::query()->where('email', 'ada@example.com')->value('id');

        SavedView::create([
            'table_key' => 'members',
            'user_id' => $olive,
            'label' => 'Admins only',
            // A role FILTER rather than a sort, because `role` is not sortable()
            // on this table: a stored `sort=-role` would have been a SECOND
            // accidentally drifted view, and only one of these is meant to drift.
            'parameters' => ['filter' => ['role' => ['values' => ['admin']]], 'sort' => 'name', 'per_page' => '10'],
            // The reader's own layout, travelling with the view, and chosen to
            // be VISIBLY different rather than merely present: Role is hidden and
            // Registered moves ahead of Email, so applying the view changes the
            // header row a reader can see. `avatar` leads because it is fixed()
            // and the manager pins it to the start edge however it is stored.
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
            // `score` is not a column on this table, let alone a sortable one. It
            // is the schema drift a stored view cannot prevent and the D2 contract
            // has to answer for.
            'parameters' => ['sort' => '-score', 'per_page' => '10'],
            'is_default' => false,
            'shared' => false,
        ]);
    }
}
