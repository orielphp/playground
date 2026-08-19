<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ADR-0068 demo: the non-navigating save's surface. A settings RECORD with an
// owner, rather than a column bolted onto `projects`, because the authorization
// boundary is the point of the demo and `owner_id` here has one job: deciding who
// may write this row. `projects.owner_id` could not be reused, since ProjectSeeder
// deliberately assigns it the LATEST user so the record picker's optionsLimit(5)
// exclusion has a positive control.
//
// `notifications_enabled` is the save-on-change trigger (a toggle), and
// `visibility` plus `seat_limit` are the button-saved section, so one table
// carries both of the elected D4 triggers.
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
