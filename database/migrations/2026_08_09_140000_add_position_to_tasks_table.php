<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The record-reorder sequence column, nullable on purpose: the permute write normalises nulls from
 * the table's current maximum, so a never-populated sequence column still reorders on the first
 * drag, and NOT NULL DEFAULT 0 would hide that path. The seeder stamps the two demo projects and
 * leaves the query-builder fixtures null, so both halves are reachable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->integer('position')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn('position');
        });
    }
};
