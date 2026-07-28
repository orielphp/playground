<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0043 amendment. The repeater shipped demonstrated on one surface only, an
 * ordinary resource form, which left two interactions the ADR itself recorded
 * as unverified: a repeater inside a MODAL form, and one inside a RELATION
 * MANAGER's form. The tasks relation manager is both at once, since its create
 * and edit forms open in modals, so one JSON column buys both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->json('steps')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn('steps');
        });
    }
};
