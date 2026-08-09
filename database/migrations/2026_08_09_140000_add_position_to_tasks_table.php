<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0055 D6, the record-reordering demo's sequence column, added under the
 * authorization the V3 session carried.
 *
 * NULLABLE, and that is the demo rather than a shortcut. The permute write
 * normalises nulls from the table's current maximum precisely so a table whose
 * sequence column has never been populated still reorders on the first drag, and
 * a column that arrived NOT NULL DEFAULT 0 would hide that path behind a
 * migration nobody writes twice. The seeder stamps distinct positions on the two
 * demo projects and leaves the query-builder fixtures null, so both halves are
 * reachable in a browser.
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
