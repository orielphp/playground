<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A project HasMany tasks, for the relation manager.
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->boolean('done')->default(false);
            $table->date('due_date')->nullable();
            $table->timestamps();
        });

        // One JSON column feeds the view page's KeyValueEntry and RepeatableEntry.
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
