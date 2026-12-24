<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->jsonb('content');
            $table->boolean('keep_redirect');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('token_name')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};
