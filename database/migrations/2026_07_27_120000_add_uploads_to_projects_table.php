<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upload demo columns. `brief_path` is the single-file shape (a storage path, never a token: the
 * token travels between endpoint and submit, and the record stores where the file ended up), and
 * `attachments` the multiple() shape, a JSON list of the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->string('brief_path')->nullable();
            $table->json('attachments')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['brief_path', 'attachments']);
        });
    }
};
