<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0047 demo 2: a polymorphic labels relation, a MorphToMany with a pivot
 * `note` column. `labelables` carries both the project and the task morph rows,
 * which is the whole point of the demo: the morph type is what keeps a label
 * attached to a Task from ever excluding it from a Project's picker.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('labels', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('labelables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('label_id');
            $table->morphs('labelable');
            $table->string('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('labelables');
        Schema::dropIfExists('labels');
    }
};
