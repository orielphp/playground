<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ADR-0034 demo columns. budget is the summarized numeric column (nullable on
 * purpose, so the demo exercises a Sum and an Average over a set with holes in
 * it), and colour is the ColorColumn's swatch source.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->unsignedInteger('budget')->nullable();
            $table->string('colour')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['budget', 'colour']);
        });
    }
};
