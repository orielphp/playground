<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Editable-column demo columns: is_featured backs the ToggleColumn and code the TextInputColumn;
// status backs the SelectColumn. A short string is added rather than making name editable, so name
// keeps the row link: an editable column cannot hold the row anchor.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false);
            $table->string('code')->nullable();
            // Backs the cell action, so the Archive button does something real.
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
