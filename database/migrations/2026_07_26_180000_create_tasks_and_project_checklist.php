<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The ADR-0037 relation-manager demo: a project HasMany tasks.
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->boolean('done')->default(false);
            $table->date('due_date')->nullable();
            $table->timestamps();
        });

        // Closes the ADR-0036 demo gap: KeyValueEntry and RepeatableEntry both
        // shipped with no record attribute to read, so the view page could not
        // demonstrate either. One JSON column feeds both.
        Schema::table('projects', function (Blueprint $table) {
            $table->json('checklist')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('checklist');
        });
    }
};
