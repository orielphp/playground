<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0047 demo 1: a project's collaborators, a BelongsToMany with a pivot
 * `role` column. No timestamps, matching the other small pivot-shaped tables
 * in this app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('user_id');
            $table->string('role')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_user');
    }
};
