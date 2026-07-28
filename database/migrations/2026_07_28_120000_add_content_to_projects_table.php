<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0043 B1's demo column. A Builder stores an ordered list of TYPED blocks,
 * `[{"type": "heading", "data": {...}}, ...]`, which is v5's own stored shape and
 * the reason this is a json column rather than a set of typed ones: the shape of
 * `data` depends on the block's `type`, so no fixed set of columns describes it.
 *
 * Deliberately separate from `checklist`, which the Repeater demo owns. The two
 * fields exist to show the difference between an untyped and a typed collection,
 * and sharing one column would hide it.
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
