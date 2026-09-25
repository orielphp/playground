<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The jsonPath() demo column. metadata is cast through AsArrayObject, a class cast
 * `Model::hasCast()` cannot recognise as JSON, so a dot path over it is display-only until the
 * column declares jsonPath().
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
