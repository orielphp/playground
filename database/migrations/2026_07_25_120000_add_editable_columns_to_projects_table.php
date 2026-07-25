<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ADR-0033 demo columns. is_featured backs the ToggleColumn and code backs the
// TextInputColumn; status (already present) backs the SelectColumn. A short
// string is added rather than making name editable so name keeps carrying the
// row link to the edit page: an editable column cannot hold the row anchor,
// since a control nested inside a navigating <a> is unusable (L1).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false);
            $table->string('code')->nullable();
            // Backs the L2 cell action, so the demo's Archive button does
            // something real rather than posting to an invented route.
            $table->timestamp('archived_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['is_featured', 'code', 'archived_at']);
        });
    }
};
