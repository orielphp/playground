<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ADR-0069 demo: the storage a saved view needs, owned by the APPLICATION.
//
// This table is the whole point of the demo. Oriel never ships it, exactly as it
// ships no table for the cell edit (ADR-0033), the reorder (ADR-0055) or the
// non-navigating save (ADR-0068): core validates and shapes, and the app's own
// controller writes. What the demo has to show is how little an app needs.
//
// The shape follows the consumer rather than being invented. the consumer keeps its
// saved views in `searches`: an owner, a name, a `shared` flag, a JSON `params`
// blob holding the filter query string, and a JSON `columns` list, all in ONE
// row (`app/Domain/Search/Search.php`). The two differences here are deliberate.
// `table_key` is explicit where the consumer uses `area` plus four other discriminators,
// because Oriel's unit is a table rather than a screen. And `is_default` exists
// where the consumer has no default-view flag at all (verified: zero matches across its
// search module), because that flag is what ADR-0069 D5 ships in place of session
// persistence.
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
            // The ADR-0069 D3 column payload, present only on a view that opted
            // into carrying the reader's column layout.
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
