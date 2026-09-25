<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The query builder's relationship aggregate reads this column through
 * `NumberConstraint::make('task_estimate')->attribute('tasks.estimate')`. Nullable, so the
 * aggregates run over related rows that carry no estimate.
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
