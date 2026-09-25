<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * budget is the summarized numeric column, nullable so a Sum and an Average run over a set with
 * holes; colour is the ColorColumn's swatch source.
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
