<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The sidebar counts a status on five tables and the demo account's unread notifications on every
 * request; without these each count reads its whole table.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private array $indexes = [
        'notifications' => ['notifiable_type', 'notifiable_id', 'read_at'],
        'hr_expenses' => ['status'],
        'hr_leave_requests' => ['status'],
        'hr_projects' => ['status'],
        'hr_tasks' => ['status'],
        'shop_orders' => ['status'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns));
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($columns));
        }
    }
};
