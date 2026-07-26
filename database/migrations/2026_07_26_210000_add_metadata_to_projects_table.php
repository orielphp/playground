<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The jsonPath() demo column (ADR-0038 Q3, core commit 275fbf7). metadata is
 * cast through AsArrayObject in the model, a CLASS cast that Model::hasCast()
 * cannot recognise as JSON, so a dot path over it is display-only until the
 * column declares jsonPath() itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->json('metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('metadata');
        });
    }
};
