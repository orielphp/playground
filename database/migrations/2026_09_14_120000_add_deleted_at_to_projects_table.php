<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ADR-0080 demo: the one column Laravel's SoftDeletes trait needs.
//
// UNLIKE the saved-views table beside it, this is not storage Oriel declined to
// ship — it is Laravel's own convention, and Oriel's soft-delete family is
// written against `SoftDeletes` rather than against a column of its own. What
// the demo has to show is that the family needs nothing else: no Oriel table,
// no registry, no flag on the resource beyond the one-line
// `recordRouteBindingWithoutScopes()` override that lets a trashed record be
// opened at all.
//
// It sits beside `archived_at` (2026_07_25_120000), which is deliberate and
// worth stating because the two look alike and are not: `archived_at` is an
// APP-OWNED flag with its own controller and its own "hide but keep" meaning,
// and it stays exactly as it was. This column is Eloquent's, and only the
// soft-delete family reads it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
