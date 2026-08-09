<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0054 slice 2: the query builder's relationship aggregate demo reads this
 * column through `NumberConstraint::make('task_estimate')->attribute('tasks.estimate')`,
 * so a project's estimate total, average, minimum and maximum all have
 * something to compute. Nullable, because an aggregate over a relation with
 * rows that carry no estimate is exactly the gap the demo's Sum/Average/Max/Min
 * vocabulary is meant to be exercised against.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->integer('estimate')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn('estimate');
        });
    }
};
