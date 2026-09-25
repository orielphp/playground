<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The one column Laravel's SoftDeletes trait needs. The soft-delete family is written against
// `SoftDeletes`, so it needs nothing else: no Oriel table, no registry, no flag beyond the
// resource's `recordRouteBindingWithoutScopes()` override that lets a trashed record open.
//
// Not to be confused with `archived_at`, an app-owned flag with its own controller and a
// hide-but-keep meaning; only the soft-delete family reads this column.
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
