<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rich editor's column. Its own, because every other text column on `projects` carries another
 * demo (`description` the markdown editor, `content` the Builder, `checklist` the Repeater,
 * `metadata` the KeyValue, `code` the editable cell, `brief_path` the upload). `description`
 * beside `body` shows the two editors as siblings sharing a toolbar concern and an attachment
 * contract but no engine or state format. `longText`, because HTML is bulkier than the markdown
 * that produces it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->longText('body')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('body');
        });
    }
};
