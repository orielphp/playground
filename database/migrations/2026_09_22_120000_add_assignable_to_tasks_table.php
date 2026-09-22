<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ADR-0092 demo: the polymorphic pair a MorphToSelect points at.
//
// No model in this playground had a `morphTo` at all before this. `Project`
// has a `morphToMany` to labels, which is the OTHER side of a morph, the side
// where Eloquent sets the type itself and nothing has to be picked. A
// MorphToSelect exists for the side where a reader chooses both the type and
// the record, so the demo needs one.
//
// `nullableMorphs()` is Eloquent's own helper for the pair, and its default
// naming is exactly what the field derives from the relation name: a
// `morphTo('assignable')` reads `assignable_type` and `assignable_id`. That
// convention being Laravel's rather than Oriel's is what lets the field work
// without a live model behind it.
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
