<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('block_reviews', function (Blueprint $table) {
            $table->id();
            $table->text('type')->unique();
            $table->text('hash');
            $table->text('state');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('token_name')->nullable();
            $table->boolean('is_local')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('block_reviews');
    }
};
