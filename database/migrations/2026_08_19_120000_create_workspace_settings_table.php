<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The non-navigating save's surface: a settings record with an owner, because the authorization
// boundary is the point and `owner_id` here only decides who may write. `projects.owner_id` could
// not serve: ProjectSeeder assigns it the latest user for the picker's optionsLimit(5) control.
// `notifications_enabled` is the save-on-change toggle, and `visibility` plus `seat_limit` the
// button-saved section.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->boolean('notifications_enabled')->default(false);
            $table->string('visibility')->default('private');
            $table->unsignedInteger('seat_limit')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_settings');
    }
};
