<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Builder's column: an ordered list of typed blocks, `[{"type": "heading", "data": {...}},
 * ...]`, v5's stored shape. JSON because `data` depends on each block's `type`. Separate from
 * `checklist` (the Repeater's), so the untyped and typed collections stay distinguishable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->json('content')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('content');
        });
    }
};
