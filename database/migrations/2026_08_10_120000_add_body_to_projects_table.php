<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0057 D6's demo column.
 *
 * A column of its own rather than a shared one, because every other text column
 * on `projects` is already load-bearing for a different demo: `description` is
 * ADR-0056's MarkdownEditor, `content` is the Builder's typed blocks, `checklist`
 * is the Repeater, `metadata` is the KeyValue, `code` is ADR-0033's editable cell
 * and `brief_path` is the upload. Riding one of them would have deleted a demo to
 * add a demo.
 *
 * Keeping `description` beside `body` is the point rather than an accident: the
 * two editors are siblings that share a toolbar concern and an attachment
 * contract but no engine, no state format and no widget, and having both on one
 * record is what makes that visible in the playground.
 *
 * `longText` rather than `text`, because HTML is bulkier than the markdown that
 * produces it: the same document costs more here than in `description`.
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
