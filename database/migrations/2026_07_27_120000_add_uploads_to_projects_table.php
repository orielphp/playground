<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0042's demo columns. `brief_path` is the single-file shape (a storage
 * path, never a token: a token is what travels between the endpoint and the
 * submit, and the record stores where the file ended up), and `attachments` is
 * the multiple() shape, a JSON list of the same.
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
