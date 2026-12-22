<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->unsignedBigInteger('revision')->default(1);
        });

        Schema::create('revisions', function (Blueprint $table) {
            $table->id();
            // Null is the site.
            $table->foreignId('page_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->jsonb('content');
            $table->string('summary');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('token_name')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['page_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');

        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('revision');
        });
    }
};
