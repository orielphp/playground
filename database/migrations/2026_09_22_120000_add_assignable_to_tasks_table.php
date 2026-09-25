<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The polymorphic pair a MorphToSelect points at, the side of a morph where the reader picks both
// type and record (Project's `morphToMany` to labels is the other side, where Eloquent sets the
// type). `nullableMorphs()` names the columns as the field derives them from the relation
// (`assignable_type`, `assignable_id`), which is Laravel's convention, so the field works without
// a live model.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->nullableMorphs('assignable');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropMorphs('assignable');
        });
    }
};
