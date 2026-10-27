<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The storage a saved view needs, owned by the application: Oriel ships no table, as for the cell
// edit, the reorder or the non-navigating save; core validates and shapes, and the app's
// controller writes.
//
// The shape follows the trial consumer's saved-search table: an owner, a name, a `shared` flag, a JSON
// `params` blob and a JSON `columns` list in one row. `table_key` is explicit because Oriel's unit
// is a table rather than a screen, and `is_default` exists (the consumer has none) because a default view
// is what ships in place of session persistence.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            // The table's own wire id, so one app can serve views for many tables.
            $table->string('table_key')->index();
            // Null means a view the whole workspace shares rather than one
            // reader's. The authorization closure is what decides who may change
            // it; this column only says whose it is.
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('label');
            // The canonical parameters `Table::validateSavedView()` handed back.
            // The app stores what the boundary gave it and hands it back
            // unchanged, so it never has to know what is inside.
            $table->json('parameters');
            // The column payload, present only on a view that opted into carrying the reader's
            // column layout.
            $table->json('columns')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('shared')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_views');
    }
};
