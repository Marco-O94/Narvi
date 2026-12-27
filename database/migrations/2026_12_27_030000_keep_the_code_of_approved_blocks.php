<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('block_reviews', function (Blueprint $table) {
            // What the checks of a block with code found. Null until they ran, and an empty list when it passed.
            $table->jsonb('violations')->nullable();
        });

        Schema::create('block_versions', function (Blueprint $table) {
            $table->id();
            $table->text('type');
            $table->text('hash');
            // As JSON: the source of a block can hold what a text of PostgreSQL cannot.
            $table->text('files');
            $table->text('built');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('approved_at');
            $table->unique(['type', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('block_versions');
        Schema::table('block_reviews', function (Blueprint $table) {
            $table->dropColumn('violations');
        });
    }
};
